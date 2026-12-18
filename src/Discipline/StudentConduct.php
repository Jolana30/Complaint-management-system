<?php

declare(strict_types=1);

namespace AmboCMS\Discipline;

use AmboCMS\Database\SupabaseDb;
use DomainException;
use PDO;

/**
 * Student conduct cases for repeated false complaints (decided 6 Dec 2026).
 * Opened automatically at two active warnings. The Disciplinary Committee decides the
 * penalty and must record the rule it rests on (Ambo University's rules and the Ethiopian
 * Higher Education Proclamation). The student may appeal to the President within 7 days.
 */
final class StudentConduct
{
    public const APPEAL_DAYS = 7;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<int, string> $warningIds
     */
    public function openIfNeeded(string $studentUuid, array $warningIds, ?int $now = null): ?string
    {
        if (SupabaseDb::findOne(
            $this->pdo,
            "SELECT id FROM student_conduct_cases WHERE student_uuid = :s AND status IN ('open', 'decided', 'appealed') LIMIT 1",
            ['s' => $studentUuid]
        ) !== null) {
            return null; // already being handled
        }
        $id = SupabaseDb::uuid();
        SupabaseDb::insert($this->pdo, 'student_conduct_cases', [
            'id' => $id,
            'student_uuid' => $studentUuid,
            'warning_ids' => self::idArray($warningIds),
            'status' => 'open',
            'opened_at' => StudentWarnings::iso($now ?? time()),
        ]);
        return $id;
    }

    /**
     * @param array<string, mixed> $actor
     * @return array<string, mixed>
     */
    public function recordPenalty(array $actor, string $caseId, string $penalty, string $legalBasis, ?int $now = null): array
    {
        if (($actor['role'] ?? '') !== 'dc') {
            throw new DomainException('Only the Disciplinary Committee decides the penalty.', 403);
        }
        $case = $this->get($caseId);
        if ($case['status'] !== 'open') {
            throw new DomainException('A penalty is already recorded for this case.', 422);
        }
        $penalty = trim($penalty);
        $legalBasis = trim($legalBasis);
        if ($penalty === '' || mb_strlen($penalty) > 300) {
            throw new DomainException('Write the penalty decided (up to 300 characters).', 422);
        }
        if (mb_strlen($legalBasis) < 10 || mb_strlen($legalBasis) > 2000) {
            throw new DomainException('Name the rule the penalty rests on (10 to 2,000 characters): the article of Ambo University\'s rules or the Ethiopian Higher Education Proclamation.', 422);
        }
        $now ??= time();
        SupabaseDb::update($this->pdo, 'student_conduct_cases', [
            'status' => 'decided',
            'penalty' => $penalty,
            'legal_basis' => $legalBasis,
            'decided_by' => $actor['id'],
            'decided_at' => StudentWarnings::iso($now),
            'appeal_deadline_at' => StudentWarnings::iso($now + self::APPEAL_DAYS * 86400),
        ], ['id' => $caseId]);
        return $this->get($caseId);
    }

    /**
     * @param array<string, mixed> $actor the student
     * @return array<string, mixed>
     */
    public function appeal(array $actor, string $caseId, string $grounds, ?int $now = null): array
    {
        $case = $this->get($caseId);
        if (($actor['role'] ?? '') !== 'student' || (string) $case['student_uuid'] !== (string) ($actor['id'] ?? '')) {
            throw new DomainException('Case not found.', 404);
        }
        if ($case['status'] !== 'decided') {
            throw new DomainException('This decision can no longer be appealed.', 422);
        }
        if (StudentWarnings::iso($now ?? time()) > (string) $case['appeal_deadline_at']) {
            throw new DomainException('The 7-day appeal period has ended.', 422);
        }
        $cleanGrounds = trim($grounds);
        if (mb_strlen($cleanGrounds) < 20 || mb_strlen($cleanGrounds) > 2000) {
            throw new DomainException('Explain why you are appealing (20 to 2,000 characters).', 422);
        }
        SupabaseDb::update($this->pdo, 'student_conduct_cases', ['status' => 'appealed', 'appeal_grounds' => $cleanGrounds], ['id' => $caseId]);
        return $this->get($caseId);
    }

    /**
     * The President decides the appeal: 'upheld', 'changed' (with a new penalty) or 'overturned'.
     *
     * @param array<string, mixed> $actor
     * @return array<string, mixed>
     */
    public function decideAppeal(array $actor, string $caseId, string $outcome, string $reason, string $newPenalty = '', ?int $now = null): array
    {
        if (($actor['role'] ?? '') !== 'president') {
            throw new DomainException('Only the President decides this appeal.', 403);
        }
        $case = $this->get($caseId);
        if ($case['status'] !== 'appealed') {
            throw new DomainException('There is no appeal waiting on this case.', 422);
        }
        $this->assertDidNotConfirmTheWarnings($actor, $case);
        if (!in_array($outcome, ['upheld', 'changed', 'overturned'], true)) {
            throw new DomainException('Choose: uphold, change or overturn the penalty.', 422);
        }
        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 20 || mb_strlen($cleanReason) > 2000) {
            throw new DomainException('State the reasons for the decision (20 to 2,000 characters).', 422);
        }
        $cleanNewPenalty = trim($newPenalty);
        if ($outcome === 'changed' && ($cleanNewPenalty === '' || mb_strlen($cleanNewPenalty) > 300)) {
            throw new DomainException('Write the new penalty (up to 300 characters).', 422);
        }
        $patch = [
            'status' => $outcome,
            'appeal_decision' => $cleanReason,
            'appeal_decided_by' => $actor['id'],
            'appeal_decided_at' => StudentWarnings::iso($now ?? time()),
        ];
        if ($outcome === 'changed') {
            $patch['penalty'] = $cleanNewPenalty;
        }
        SupabaseDb::update($this->pdo, 'student_conduct_cases', $patch, ['id' => $caseId]);
        return $this->get($caseId);
    }

    /**
     * @param array<string, mixed> $actor
     * @return array<int, array<string, mixed>>
     */
    public function listForUser(array $actor): array
    {
        $role = (string) ($actor['role'] ?? '');
        if (!in_array($role, ['student', 'dc', 'president'], true)) {
            throw new DomainException('Only students, the Disciplinary Committee, and the President may view student conduct cases.', 403);
        }

        if ($role === 'student') {
            $rows = SupabaseDb::fetchAll(
                $this->pdo,
                'SELECT * FROM student_conduct_cases WHERE student_uuid = :s ORDER BY opened_at DESC',
                ['s' => (string) ($actor['id'] ?? '')]
            );
        } else {
            $rows = SupabaseDb::fetchAll(
                $this->pdo,
                "SELECT * FROM student_conduct_cases ORDER BY CASE WHEN status IN ('open', 'appealed') THEN 0 ELSE 1 END, opened_at DESC"
            );
        }

        return $this->hydrateCases($rows, $actor);
    }

    /**
     * @param array<string, mixed> $actor
     * @return array<string, mixed>|null
     */
    public function findForUser(string $caseId, array $actor): ?array
    {
        $role = (string) ($actor['role'] ?? '');
        if (!in_array($role, ['student', 'dc', 'president'], true)) {
            throw new DomainException('Only students, the Disciplinary Committee, and the President may view student conduct cases.', 403);
        }
        $row = SupabaseDb::findOne($this->pdo, 'SELECT * FROM student_conduct_cases WHERE id = :id LIMIT 1', ['id' => $caseId]);
        if ($row === null) {
            return null;
        }
        if ($role === 'student' && (string) $row['student_uuid'] !== (string) ($actor['id'] ?? '')) {
            return null;
        }
        return $this->hydrateCases([$row], $actor)[0];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function warningsForStudent(string $studentUuid, ?int $now = null): array
    {
        $nowIso = StudentWarnings::iso($now ?? time());
        $rows = SupabaseDb::fetchAll(
            $this->pdo,
            'SELECT id, student_uuid, complaint_id, facts, proof_attachment_id, issued_by, issued_at, appeal_deadline_at, status, decided_by, confirmed_at, expires_at
             FROM student_warnings WHERE student_uuid = :s ORDER BY issued_at DESC',
            ['s' => $studentUuid]
        );
        foreach ($rows as &$w) {
            $w['is_active'] = ($w['status'] ?? '') === 'confirmed'
                && !empty($w['expires_at'])
                && (string) $w['expires_at'] > $nowIso;
        }
        unset($w);
        return $rows;
    }

    /**
     * Nobody decides an appeal against their own decision.
     *
     * This case exists only because warnings were confirmed. Usually the VPAA confirmed
     * them and the President hears this appeal, which is two different offices. But a
     * complaint naming the department's own HoD is handled by the VPAA, so the appeal
     * against that warning goes to the President instead - and if the same President then
     * heard this appeal, the student would have been refused twice by one person.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $case
     */
    private function assertDidNotConfirmTheWarnings(array $actor, array $case): void
    {
        if ($this->didConfirmAnyWarning($actor, $case)) {
            throw new DomainException(
                'You decided the warning appeal that led to this case, so this appeal has to be heard by someone else.',
                403
            );
        }
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $case
     */
    private function didConfirmAnyWarning(array $actor, array $case): bool
    {
        $warningIds = self::parseIdArray($case['warning_ids'] ?? []);
        if ($warningIds === []) {
            return false;
        }

        $placeholders = implode(',', array_fill(0, count($warningIds), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM student_warnings WHERE decided_by = ? AND id IN ({$placeholders}) LIMIT 1"
        );
        $stmt->execute(array_merge([(string) ($actor['id'] ?? '')], $warningIds));

        return $stmt->fetch() !== false;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, mixed> $actor
     * @return array<int, array<string, mixed>>
     */
    private function hydrateCases(array $rows, array $actor): array
    {
        if ($rows === []) {
            return [];
        }

        $profileIds = [];
        $warningIds = [];
        foreach ($rows as $row) {
            foreach (['student_uuid', 'decided_by', 'appeal_decided_by'] as $col) {
                if (!empty($row[$col])) {
                    $profileIds[] = (string) $row[$col];
                }
            }
            foreach (self::parseIdArray($row['warning_ids'] ?? []) as $wid) {
                $warningIds[] = $wid;
            }
        }
        $profileIds = array_values(array_unique($profileIds));
        $warningIds = array_values(array_unique($warningIds));

        $profiles = $this->fetchMapById('profiles', 'id, full_name, institutional_id, department', $profileIds);
        $warnings = $this->fetchMapById(
            'student_warnings',
            'id, student_uuid, complaint_id, facts, proof_attachment_id, issued_at, appeal_deadline_at, status, decided_by, confirmed_at, expires_at',
            $warningIds
        );

        $actorId = (string) ($actor['id'] ?? '');
        $isPresident = ($actor['role'] ?? '') === 'president';
        $nowIso = StudentWarnings::iso(time());

        $out = [];
        foreach ($rows as $row) {
            $wIds = self::parseIdArray($row['warning_ids'] ?? []);
            $linkedWarnings = [];
            $actorConfirmedWarning = false;
            foreach ($wIds as $wid) {
                if (!isset($warnings[$wid])) {
                    continue;
                }
                $w = $warnings[$wid];
                $w['is_active'] = ($w['status'] ?? '') === 'confirmed'
                    && !empty($w['expires_at'])
                    && (string) $w['expires_at'] > $nowIso;
                if ($actorId !== '' && (string) ($w['decided_by'] ?? '') === $actorId) {
                    $actorConfirmedWarning = true;
                }
                $linkedWarnings[] = $w;
            }
            if ($isPresident && !$actorConfirmedWarning && $linkedWarnings === [] && $wIds !== []) {
                $actorConfirmedWarning = $this->didConfirmAnyWarning($actor, $row);
            }

            $student = $profiles[(string) ($row['student_uuid'] ?? '')] ?? null;
            $decider = !empty($row['decided_by']) ? ($profiles[(string) $row['decided_by']] ?? null) : null;
            $appealDecider = !empty($row['appeal_decided_by']) ? ($profiles[(string) $row['appeal_decided_by']] ?? null) : null;

            $row['warning_ids'] = $wIds;
            $row['warnings'] = $linkedWarnings;
            $row['student_name'] = $student['full_name'] ?? 'Student';
            $row['student_id'] = $student['institutional_id'] ?? '';
            $row['department'] = $student['department'] ?? '';
            $row['decided_by_name'] = $decider['full_name'] ?? null;
            $row['appeal_decided_by_name'] = $appealDecider['full_name'] ?? null;
            $row['can_president_decide'] = $isPresident ? !$actorConfirmedWarning : null;
            $out[] = $row;
        }
        return $out;
    }

    /**
     * @param array<int, string> $ids
     * @return array<string, array<string, mixed>>
     */
    private function fetchMapById(string $table, string $cols, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        try {
            $stmt = $this->pdo->prepare("SELECT {$cols} FROM {$table} WHERE id IN ({$placeholders})");
            $stmt->execute(array_values($ids));
            $map = [];
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $map[(string) $row['id']] = $row;
            }
            return $map;
        } catch (\PDOException) {
            return [];
        }
    }

    /**
     * @return array<int, string>
     */
    private static function parseIdArray(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map('strval', $value), static fn (string $v): bool => $v !== ''));
        }
        if (!is_string($value)) {
            return [];
        }
        $trimmed = trim($value);
        if ($trimmed === '' || $trimmed === '{}' || $trimmed === '[]') {
            return [];
        }
        if (str_starts_with($trimmed, '[')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                return self::parseIdArray($decoded);
            }
        }
        return array_values(array_filter(
            array_map('trim', explode(',', trim($trimmed, '{}'))),
            static fn (string $v): bool => $v !== ''
        ));
    }

    /**
     * @return array<string, mixed>
     */
    public function get(string $caseId): array
    {
        $row = SupabaseDb::findOne($this->pdo, 'SELECT * FROM student_conduct_cases WHERE id = :id LIMIT 1', ['id' => $caseId]);
        if ($row === null) {
            throw new DomainException('Case not found.', 404);
        }
        return $row;
    }

    /**
     * @param array<int, string> $ids
     */
    private static function idArray(array $ids): string
    {
        // Postgres array literal; stored as text by SQLite in tests.
        return '{' . implode(',', array_map(static fn (string $id): string => preg_replace('/[^0-9a-f-]/i', '', $id) ?? '', $ids)) . '}';
    }
}
