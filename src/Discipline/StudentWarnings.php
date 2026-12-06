<?php

declare(strict_types=1);

namespace AmboCMS\Discipline;

use AmboCMS\Admin\RoleManager;
use DomainException;
use PDO;

/**
 * Warnings for false complaints (decided 6 Dec 2026).
 *
 *  - The HoD (or the VPAA, on a complaint that names the HoD) marks a complaint as a
 *    "false complaint" with the facts and attached proof. That issues a warning.
 *  - A warning counts only once confirmed: the 7-day appeal to the VPAA ran out, or
 *    the VPAA refused the appeal. An upheld appeal overturns it.
 *  - A confirmed warning stays active for one academic year (two semesters), then stops
 *    counting. It is never deleted: the record is kept.
 *  - Two active warnings open a student conduct case for the Disciplinary Committee.
 */
final class StudentWarnings
{
    public const APPEAL_DAYS = 7;
    public const ACTIVE_DAYS = 365; // one academic year, two semesters
    public const THRESHOLD = 2;
    public const MIN_FACTS = 30;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function issue(string $complaintId, string $studentUuid, string $issuedBy, string $facts, string $proofAttachmentId, ?int $now = null): string
    {
        $now ??= time();
        $id = RoleManager::uuid();
        $stmt = $this->pdo->prepare(
            "INSERT INTO student_warnings (id, student_uuid, complaint_id, facts, proof_attachment_id, issued_by, issued_at, appeal_deadline_at, status)
             VALUES (:id, :s, :c, :f, :p, :by, :at, :deadline, 'pending_appeal')"
        );
        $stmt->execute([
            'id' => $id, 's' => $studentUuid, 'c' => $complaintId, 'f' => $facts, 'p' => $proofAttachmentId, 'by' => $issuedBy,
            'at' => self::iso($now), 'deadline' => self::iso($now + self::APPEAL_DAYS * 86400),
        ]);
        return $id;
    }

    /** The student appealed the decision on this complaint: the warning waits for the VPAA. */
    public function onAppealFiled(string $complaintId): void
    {
        $stmt = $this->pdo->prepare("UPDATE student_warnings SET status = 'under_appeal' WHERE complaint_id = :c AND status = 'pending_appeal'");
        $stmt->execute(['c' => $complaintId]);
    }

    public function warningUnderAppeal(string $complaintId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM student_warnings WHERE complaint_id = :c AND status = 'under_appeal' LIMIT 1");
        $stmt->execute(['c' => $complaintId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * The VPAA decides the appeal. Returns the student's UUID if this confirmation
     * brings them to the threshold (so a conduct case is opened), else null.
     */
    public function decideAppeal(string $complaintId, bool $upholdWarning, string $decidedBy, ?int $now = null): ?string
    {
        $w = $this->warningUnderAppeal($complaintId);
        if ($w === null) {
            throw new DomainException('There is no warning under appeal on this complaint.', 422);
        }
        if (!$upholdWarning) {
            $stmt = $this->pdo->prepare("UPDATE student_warnings SET status = 'overturned', decided_by = :by WHERE id = :id");
            $stmt->execute(['by' => $decidedBy, 'id' => $w['id']]);
            return null;
        }
        return $this->confirm($w, $decidedBy, $now);
    }

    /**
     * Daily: confirm warnings whose 7 days passed with no appeal.
     *
     * @return array<int, string> students who reached the threshold
     */
    public function confirmExpiredAppealWindows(?int $now = null): array
    {
        $now ??= time();
        $stmt = $this->pdo->prepare("SELECT * FROM student_warnings WHERE status = 'pending_appeal' AND appeal_deadline_at <= :now");
        $stmt->execute(['now' => self::iso($now)]);
        $reached = [];
        foreach ($stmt->fetchAll() ?: [] as $w) {
            $student = $this->confirm($w, null, $now);
            if ($student !== null) {
                $reached[] = $student;
            }
        }
        return array_values(array_unique($reached));
    }

    public function activeCount(string $studentUuid, ?int $now = null): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS n FROM student_warnings WHERE student_uuid = :s AND status = 'confirmed' AND expires_at > :now"
        );
        $stmt->execute(['s' => $studentUuid, 'now' => self::iso($now ?? time())]);
        return (int) ($stmt->fetch()['n'] ?? 0);
    }

    /**
     * @return array<int, array<string, mixed>> every warning, active or not (the record is kept)
     */
    public function historyFor(string $studentUuid): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM student_warnings WHERE student_uuid = :s ORDER BY issued_at');
        $stmt->execute(['s' => $studentUuid]);
        return $stmt->fetchAll() ?: [];
    }

    /**
     * @param array<string, mixed> $w
     */
    private function confirm(array $w, ?string $decidedBy, ?int $now): ?string
    {
        $now ??= time();
        $stmt = $this->pdo->prepare(
            "UPDATE student_warnings SET status = 'confirmed', decided_by = :by, confirmed_at = :at, expires_at = :exp WHERE id = :id"
        );
        $stmt->execute(['by' => $decidedBy, 'at' => self::iso($now), 'exp' => self::iso($now + self::ACTIVE_DAYS * 86400), 'id' => $w['id']]);

        $student = (string) $w['student_uuid'];
        if ($this->activeCount($student, $now) >= self::THRESHOLD) {
            (new StudentConduct($this->pdo))->openIfNeeded($student, $this->activeWarningIds($student, $now), $now);
            return $student;
        }
        return null;
    }

    /**
     * @return array<int, string>
     */
    private function activeWarningIds(string $studentUuid, int $now): array
    {
        $stmt = $this->pdo->prepare("SELECT id FROM student_warnings WHERE student_uuid = :s AND status = 'confirmed' AND expires_at > :now ORDER BY confirmed_at");
        $stmt->execute(['s' => $studentUuid, 'now' => self::iso($now)]);
        return array_column($stmt->fetchAll() ?: [], 'id');
    }

    public static function iso(int $ts): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $ts);
    }
}
