<?php

declare(strict_types=1);

namespace AmboCMS\Roster;

use AmboCMS\Admin\AdminLog;
use AmboCMS\Admin\RoleManager;
use AmboCMS\Admin\Settings;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Security\AuthMiddleware;
use DomainException;
use PDO;

/**
 * Which teacher teaches which course section, per department and semester.
 * There is no Registrar login: each HoD keeps their own department's list directly.
 * Teachers are always identified by account ID / staff ID, never by name.
 */
final class RosterRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * HoD only, scoped to their own department.
     *
     * @param array<string, mixed> $actor
     */
    public static function assertCanManage(array $actor, string $department): void
    {
        $role = AuthMiddleware::normalizeRole((string) ($actor['role'] ?? ''));
        if ($role !== 'hod') {
            throw new DomainException('Only a Head of Department can manage the course list.', 403);
        }
        if (trim($department) !== '' && strcasecmp(trim((string) ($actor['department'] ?? '')), trim($department)) === 0) {
            return;
        }
        throw new DomainException('You can only manage your own department\'s course list.', 403);
    }

    /**
     * @param array<string, mixed> $actor
     * @return array<int, array<string, mixed>>
     */
    public function listFor(array $actor, string $department, string $semester): array
    {
        self::assertCanManage($actor, $department);
        Settings::assertSemester($semester);
        return SupabaseDb::fetchAll(
            $this->pdo,
            'SELECT o.id, o.course_code, o.course_name, o.section, o.source, o.teacher_uuid,
                    p.full_name AS teacher_name, p.institutional_id AS teacher_staff_id, p.is_active AS teacher_active
             FROM course_offerings o JOIN profiles p ON p.id = o.teacher_uuid
             WHERE o.department = :d AND o.semester = :s
             ORDER BY upper(o.course_code), upper(o.section), p.full_name',
            ['d' => $department, 's' => $semester]
        );
    }

    /**
     * Teachers a student may name for a course this semester (active accounts only).
     *
     * @return array<int, array{id: string, full_name: string}>
     */
    public function teachersForCourse(string $department, string $courseCode, ?string $semester = null): array
    {
        $semester ??= Settings::currentSemester($this->pdo);
        return SupabaseDb::fetchAll(
            $this->pdo,
            "SELECT DISTINCT p.id, p.full_name
             FROM course_offerings o JOIN profiles p ON p.id = o.teacher_uuid
             WHERE o.department = :d AND o.semester = :s AND upper(o.course_code) = upper(:c)
               AND CAST(p.is_active AS TEXT) IN ('true', 't', '1')
             ORDER BY p.full_name",
            ['d' => $department, 's' => $semester, 'c' => trim($courseCode)]
        );
    }

    /**
     * A correction by hand, e.g. a teacher added mid-semester.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input course_code, course_name, section, teacher_staff_id
     * @return array<string, mixed>
     */
    public function addEntry(array $actor, string $department, string $semester, array $input): array
    {
        self::assertCanManage($actor, $department);
        Settings::assertSemester($semester);
        $row = self::validateRow($input, $this->pdo);
        if ($row['error'] !== null) {
            throw new DomainException($row['error'], 422);
        }
        if (SupabaseDb::findOne(
            $this->pdo,
            'SELECT 1 FROM course_offerings WHERE department = :d AND semester = :s AND upper(course_code) = upper(:c)
               AND upper(section) = upper(:sec) AND teacher_uuid = :t LIMIT 1',
            ['d' => $department, 's' => $semester, 'c' => $row['course_code'], 'sec' => $row['section'], 't' => $row['teacher_uuid']]
        ) !== null) {
            throw new DomainException('This teacher is already listed for that course and section.', 422);
        }

        $id = SupabaseDb::uuid();
        SupabaseDb::transaction($this->pdo, function () use ($id, $department, $semester, $row, $actor): void {
            $this->insert($id, $department, $semester, $row, 'manual', (string) $actor['id']);
            AdminLog::append($this->pdo, $actor, 'roster_entry_added', 'course_offering', $id, [
                'department' => $department, 'semester' => $semester, 'course_code' => $row['course_code'],
                'section' => $row['section'], 'teacher_staff_id' => $row['teacher_staff_id'],
            ]);
        });
        return ['id' => $id] + $row;
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function removeEntry(array $actor, string $entryId): void
    {
        $entry = SupabaseDb::findOne($this->pdo, 'SELECT * FROM course_offerings WHERE id = :id LIMIT 1', ['id' => $entryId]);
        if ($entry === null) {
            throw new DomainException('That course entry was not found.', 404);
        }
        self::assertCanManage($actor, (string) $entry['department']);
        SupabaseDb::transaction($this->pdo, function () use ($actor, $entryId, $entry): void {
            SupabaseDb::deleteWhere($this->pdo, 'course_offerings', ['id' => $entryId]);
            AdminLog::append($this->pdo, $actor, 'roster_entry_removed', 'course_offering', $entryId, [
                'department' => $entry['department'], 'semester' => $entry['semester'],
                'course_code' => $entry['course_code'], 'section' => $entry['section'], 'teacher_uuid' => $entry['teacher_uuid'],
            ]);
        });
    }

    /**
     * Validate a single course offering and resolve the teacher by staff ID.
     *
     * @param array<string, mixed> $input
     * @return array{course_code: string, course_name: string, section: string, teacher_staff_id: string, teacher_uuid: ?string, teacher_name: string, error: ?string}
     */
    public static function validateRow(array $input, PDO $pdo): array
    {
        $out = [
            'course_code' => strtoupper(trim((string) ($input['course_code'] ?? ''))),
            'course_name' => mb_substr(trim((string) ($input['course_name'] ?? '')), 0, 160),
            'section' => strtoupper(trim((string) ($input['section'] ?? ''))) ?: 'A',
            'teacher_staff_id' => trim((string) ($input['teacher_staff_id'] ?? '')),
            'teacher_uuid' => null,
            'teacher_name' => '',
            'error' => null,
        ];
        if ($out['course_code'] === '') {
            $out['error'] = 'Course code is empty.';
            return $out;
        }
        if (mb_strlen($out['course_code']) > 20 || preg_match('/^[\p{L}\p{N} .\/-]+$/u', $out['course_code']) !== 1) {
            $out['error'] = "Course code \"{$out['course_code']}\" is not valid (letters, numbers, spaces, . / - only; up to 20).";
            return $out;
        }
        if (mb_strlen($out['section']) > 10) {
            $out['error'] = 'Section is longer than 10 characters.';
            return $out;
        }
        if ($out['teacher_staff_id'] === '') {
            $out['error'] = 'Staff ID is empty. Teachers are matched by staff ID, not by name.';
            return $out;
        }

        $teacher = SupabaseDb::findOne(
            $pdo,
            'SELECT id, full_name, role, is_active FROM profiles WHERE lower(institutional_id) = lower(:sid) LIMIT 1',
            ['sid' => $out['teacher_staff_id']]
        );
        if ($teacher === null) {
            $out['error'] = "No account has staff ID {$out['teacher_staff_id']}. Ask ICT to create it first.";
            return $out;
        }
        // Heads of Department teach too. A complaint about the department's own HoD goes to the VPAA.
        if (!in_array((string) $teacher['role'], ['teacher', 'hod'], true)) {
            $out['error'] = "{$teacher['full_name']} ({$out['teacher_staff_id']}) is not a teaching account.";
            return $out;
        }
        if (!SupabaseDb::isActiveFlag($teacher)) {
            $out['error'] = "{$teacher['full_name']} ({$out['teacher_staff_id']}) has been deactivated.";
            return $out;
        }
        $out['teacher_uuid'] = (string) $teacher['id'];
        $out['teacher_name'] = (string) $teacher['full_name'];
        return $out;
    }

    /**
     * @param array<string, mixed> $row validated row
     */
    public function insert(string $id, string $department, string $semester, array $row, string $source, string $actorId): void
    {
        SupabaseDb::insert($this->pdo, 'course_offerings', [
            'id' => $id,
            'department' => $department,
            'semester' => $semester,
            'course_code' => $row['course_code'],
            'course_name' => $row['course_name'] === '' ? null : $row['course_name'],
            'section' => $row['section'],
            'teacher_uuid' => $row['teacher_uuid'],
            'source' => $source,
            'created_by' => $actorId,
            'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }
}
