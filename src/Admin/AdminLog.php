<?php

declare(strict_types=1);

namespace AmboCMS\Admin;

use AmboCMS\Database\SupabaseDb;
use PDO;

/**
 * Append-only log of administrative actions: role changes, approvals, account status,
 * settings and roster changes. The database refuses updates and deletes (migration 006).
 */
final class AdminLog
{
    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $details
     */
    public static function append(PDO $pdo, array $actor, string $action, string $targetType, ?string $targetId, array $details = []): void
    {
        $actorUuid = isset($actor['id']) && $actor['id'] !== '' ? (string) $actor['id'] : null;
        if ($actorUuid !== null && SupabaseDb::findOne($pdo, 'SELECT 1 FROM profiles WHERE id = :id LIMIT 1', ['id' => $actorUuid]) === null) {
            $actorUuid = null;
        }

        SupabaseDb::insert($pdo, 'admin_audit_log', [
            'actor_uuid' => $actorUuid,
            'actor_role' => (string) ($actor['role'] ?? 'system'),
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function recent(PDO $pdo, int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        return SupabaseDb::fetchAll($pdo, "SELECT * FROM admin_audit_log ORDER BY id DESC LIMIT {$limit}");
    }
}
