<?php

declare(strict_types=1);

namespace AmboCMS\Admin;

use DomainException;
use PDO;

/**
 * Settings the system administrator controls. Today: the current semester,
 * which decides which course roster students choose their teacher from.
 */
final class Settings
{
    public const SEMESTER_PATTERN = '/^\d{4}\/\d{2}-S[123]$/';

    public static function currentSemester(PDO $pdo): string
    {
        $stmt = $pdo->prepare("SELECT value FROM app_settings WHERE key = 'current_semester' LIMIT 1");
        $stmt->execute();
        $row = $stmt->fetch();
        return is_array($row) ? (string) $row['value'] : '';
    }

    public static function assertSemester(string $semester): void
    {
        if (preg_match(self::SEMESTER_PATTERN, $semester) !== 1) {
            throw new DomainException('Write the semester as academic year and term, e.g. 2026/27-S1.', 422);
        }
        // The two-digit year must follow the first one (2026/27, not 2026/29).
        $start = (int) substr($semester, 0, 4);
        if ((int) substr($semester, 5, 2) !== ($start + 1) % 100) {
            throw new DomainException('The academic year looks wrong. It should be like 2026/27.', 422);
        }
    }

    /**
     * @param array<string, mixed> $actor
     */
    public static function setCurrentSemester(PDO $pdo, array $actor, string $semester): void
    {
        RoleManager::requireSysadmin($actor);
        $semester = trim($semester);
        self::assertSemester($semester);
        $old = self::currentSemester($pdo);
        $pdo->beginTransaction();
        try {
            $del = $pdo->prepare("DELETE FROM app_settings WHERE key = 'current_semester'");
            $del->execute();
            $ins = $pdo->prepare("INSERT INTO app_settings (key, value, updated_by, updated_at) VALUES ('current_semester', :v, :by, :at)");
            $ins->execute(['v' => $semester, 'by' => $actor['id'], 'at' => gmdate('Y-m-d\TH:i:s\Z')]);
            AdminLog::append($pdo, $actor, 'setting_changed', 'setting', 'current_semester', ['from' => $old, 'to' => $semester]);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
