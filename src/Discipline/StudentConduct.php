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
        if (mb_strlen($legalBasis) < 10) {
            throw new DomainException('Name the rule the penalty rests on: the article of Ambo University\'s rules or the Ethiopian Higher Education Proclamation.', 422);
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
        if (mb_strlen(trim($grounds)) < 20) {
            throw new DomainException('Explain why you are appealing (at least 20 characters).', 422);
        }
        SupabaseDb::update($this->pdo, 'student_conduct_cases', ['status' => 'appealed', 'appeal_grounds' => trim($grounds)], ['id' => $caseId]);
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
        if (mb_strlen(trim($reason)) < 20) {
            throw new DomainException('State the reasons for the decision (at least 20 characters).', 422);
        }
        if ($outcome === 'changed' && trim($newPenalty) === '') {
            throw new DomainException('Write the new penalty.', 422);
        }
        $patch = [
            'status' => $outcome,
            'appeal_decision' => trim($reason),
            'appeal_decided_by' => $actor['id'],
            'appeal_decided_at' => StudentWarnings::iso($now ?? time()),
        ];
        if ($outcome === 'changed') {
            $patch['penalty'] = trim($newPenalty);
        }
        SupabaseDb::update($this->pdo, 'student_conduct_cases', $patch, ['id' => $caseId]);
        return $this->get($caseId);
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
        $warningIds = $case['warning_ids'] ?? [];
        if (is_string($warningIds)) {
            // Postgres hands an array back as {a,b}; SQLite keeps whatever was written.
            $warningIds = array_filter(explode(',', trim($warningIds, '{}')));
        }
        if (!is_array($warningIds) || $warningIds === []) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($warningIds), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM student_warnings WHERE decided_by = ? AND id IN ({$placeholders}) LIMIT 1"
        );
        $stmt->execute(array_merge([(string) ($actor['id'] ?? '')], array_values($warningIds)));

        if ($stmt->fetch() !== false) {
            throw new DomainException(
                'You decided the warning appeal that led to this case, so this appeal has to be heard by someone else.',
                403
            );
        }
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
