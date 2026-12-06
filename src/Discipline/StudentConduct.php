<?php

declare(strict_types=1);

namespace AmboCMS\Discipline;

use AmboCMS\Admin\RoleManager;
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
        $open = $this->pdo->prepare("SELECT id FROM student_conduct_cases WHERE student_uuid = :s AND status IN ('open', 'decided', 'appealed') LIMIT 1");
        $open->execute(['s' => $studentUuid]);
        if ($open->fetch()) {
            return null; // already being handled
        }
        $id = RoleManager::uuid();
        $stmt = $this->pdo->prepare("INSERT INTO student_conduct_cases (id, student_uuid, warning_ids, status, opened_at) VALUES (:id, :s, :w, 'open', :at)");
        $stmt->execute(['id' => $id, 's' => $studentUuid, 'w' => self::idArray($warningIds), 'at' => StudentWarnings::iso($now ?? time())]);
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
        $stmt = $this->pdo->prepare(
            "UPDATE student_conduct_cases SET status = 'decided', penalty = :p, legal_basis = :l, decided_by = :by, decided_at = :at, appeal_deadline_at = :dl WHERE id = :id"
        );
        $stmt->execute(['p' => $penalty, 'l' => $legalBasis, 'by' => $actor['id'], 'at' => StudentWarnings::iso($now),
            'dl' => StudentWarnings::iso($now + self::APPEAL_DAYS * 86400), 'id' => $caseId]);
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
        $stmt = $this->pdo->prepare("UPDATE student_conduct_cases SET status = 'appealed', appeal_grounds = :g WHERE id = :id");
        $stmt->execute(['g' => trim($grounds), 'id' => $caseId]);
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
        if (!in_array($outcome, ['upheld', 'changed', 'overturned'], true)) {
            throw new DomainException('Choose: uphold, change or overturn the penalty.', 422);
        }
        if (mb_strlen(trim($reason)) < 20) {
            throw new DomainException('State the reasons for the decision (at least 20 characters).', 422);
        }
        if ($outcome === 'changed' && trim($newPenalty) === '') {
            throw new DomainException('Write the new penalty.', 422);
        }
        $stmt = $this->pdo->prepare(
            'UPDATE student_conduct_cases SET status = :s, appeal_decision = :d, appeal_decided_by = :by, appeal_decided_at = :at'
            . ($outcome === 'changed' ? ', penalty = :p' : '') . ' WHERE id = :id'
        );
        $params = ['s' => $outcome, 'd' => trim($reason), 'by' => $actor['id'], 'at' => StudentWarnings::iso($now ?? time()), 'id' => $caseId];
        if ($outcome === 'changed') {
            $params['p'] = trim($newPenalty);
        }
        $stmt->execute($params);
        return $this->get($caseId);
    }

    /**
     * @return array<string, mixed>
     */
    public function get(string $caseId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM student_conduct_cases WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $caseId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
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
