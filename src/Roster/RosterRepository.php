<?php

declare(strict_types=1);

namespace AmboCMS\Roster;

use AmboCMS\Admin\AdminLog;
use AmboCMS\Admin\RoleManager;
use AmboCMS\Admin\Settings;
use AmboCMS\Security\AuthMiddleware;
use DomainException;
use PDO;

/**
 * Which teacher teaches which course section, per department and semester.
 * There is no Registrar login: each HoD keeps their own department's list
 * (usually by importing the Registrar's spreadsheet), and the sysadmin can help.
 * Teachers are always identified by account ID / staff ID, never by name.
 */
final class RosterRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * HoD: their own department only. Sysadmin: any department.
     *
     * @param array<string, mixed> $actor
     */
    public static function assertCanManage(array $actor, string $department): void
    {
        $role = AuthMiddleware::normalizeRole((string) ($actor['role'] ?? ''));
        if ($role === 'sysadmin') {
            return;
        }
        if ($role === 'hod' && trim($department) !== '' && strcasecmp(trim((string) ($actor['department'] ?? '')), trim($department)) === 0) {
            return;
        }
        throw new DomainException($role === 'hod'
            ? 'You can only manage your own department\'s course list.'
            : 'Only a Head of Department or system administrator can manage the course list.', 403);
    }

    /**
     * @param array<string, mixed> $actor
     * @return array<int, array<string, mixed>>
     */
    public function listFor(array $actor, string $department, string $semester): array
    {
        self::assertCanManage($actor, $department);
        Settings::assertSemester($semester);
        $stmt = $this->pdo->prepare(
            'SELECT o.id, o.course_code, o.course_name, o.section, o.source, o.teacher_uuid,
                    p.full_name AS teacher_name, p.institutional_id AS teacher_staff_id, p.is_active AS teacher_active
             FROM course_offerings o JOIN profiles p ON p.id = o.teacher_uuid
             WHERE o.department = :d AND o.semester = :s
             ORDER BY upper(o.course_code), upper(o.section), p.full_name'
        );
        $stmt->execute(['d' => $department, 's' => $semester]);
        return $stmt->fetchAll() ?: [];
    }

    /**
     * Teachers a student may name for a course this semester (active accounts only).
     *
     * @return array<int, array{id: string, full_name: string}>
     */
    public function teachersForCourse(string $department, string $courseCode, ?string $semester = null): array
    {
        $semester ??= Settings::currentSemester($this->pdo);
        $stmt = $this->pdo->prepare(
            "SELECT DISTINCT p.id, p.full_name
             FROM course_offerings o JOIN profiles p ON p.id = o.teacher_uuid
             WHERE o.department = :d AND o.semester = :s AND upper(o.course_code) = upper(:c)
               AND CAST(p.is_active AS TEXT) IN ('true', 't', '1')
             ORDER BY p.full_name"
        );
        $stmt->execute(['d' => $department, 's' => $semester, 'c' => trim($courseCode)]);
        return $stmt->fetchAll() ?: [];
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
        $row = RosterImporter::validateRow([
            'course_code' => (string) ($input['course_code'] ?? ''),
            'course_name' => (string) ($input['course_name'] ?? ''),
            'section' => (string) ($input['section'] ?? ''),
            'teacher_staff_id' => (string) ($input['teacher_staff_id'] ?? ''),
            'teacher_name' => '',
        ], $this->pdo);
        if ($row['error'] !== null) {
            throw new DomainException($row['error'], 422);
        }
        $exists = $this->pdo->prepare(
            'SELECT 1 FROM course_offerings WHERE department = :d AND semester = :s AND upper(course_code) = upper(:c)
               AND upper(section) = upper(:sec) AND teacher_uuid = :t LIMIT 1'
        );
        $exists->execute(['d' => $department, 's' => $semester, 'c' => $row['course_code'], 'sec' => $row['section'], 't' => $row['teacher_uuid']]);
        if ($exists->fetch()) {
            throw new DomainException('This teacher is already listed for that course and section.', 422);
        }

        $id = RoleManager::uuid();
        $this->pdo->beginTransaction();
        try {
            $this->insert($id, $department, $semester, $row, 'manual', (string) $actor['id']);
            AdminLog::append($this->pdo, $actor, 'roster_entry_added', 'course_offering', $id, [
                'department' => $department, 'semester' => $semester, 'course_code' => $row['course_code'],
                'section' => $row['section'], 'teacher_staff_id' => $row['teacher_staff_id'],
            ]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        return ['id' => $id] + $row;
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function removeEntry(array $actor, string $entryId): void
    {
        $stmt = $this->pdo->prepare('SELECT * FROM course_offerings WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $entryId]);
        $entry = $stmt->fetch();
        if (!is_array($entry)) {
            throw new DomainException('That course entry was not found.', 404);
        }
        self::assertCanManage($actor, (string) $entry['department']);
        $this->pdo->beginTransaction();
        try {
            $del = $this->pdo->prepare('DELETE FROM course_offerings WHERE id = :id');
            $del->execute(['id' => $entryId]);
            AdminLog::append($this->pdo, $actor, 'roster_entry_removed', 'course_offering', $entryId, [
                'department' => $entry['department'], 'semester' => $entry['semester'],
                'course_code' => $entry['course_code'], 'section' => $entry['section'], 'teacher_uuid' => $entry['teacher_uuid'],
            ]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $row validated row
     */
    public function insert(string $id, string $department, string $semester, array $row, string $source, string $actorId): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO course_offerings (id, department, semester, course_code, course_name, section, teacher_uuid, source, created_by, created_at)
             VALUES (:id, :d, :s, :c, :n, :sec, :t, :src, :by, :at)'
        );
        $stmt->execute([
            'id' => $id, 'd' => $department, 's' => $semester, 'c' => $row['course_code'],
            'n' => $row['course_name'] === '' ? null : $row['course_name'], 'sec' => $row['section'],
            't' => $row['teacher_uuid'], 'src' => $source, 'by' => $actorId, 'at' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }
}
