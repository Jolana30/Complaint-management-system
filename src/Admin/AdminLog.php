<?php

declare(strict_types=1);

namespace AmboCMS\Admin;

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
        if ($actorUuid !== null) {
            $check = $pdo->prepare('SELECT 1 FROM profiles WHERE id = :id LIMIT 1');
            $check->execute(['id' => $actorUuid]);
            if (!$check->fetch()) {
                $actorUuid = null;
            }
        }

        $stmt = $pdo->prepare(
            'INSERT INTO admin_audit_log (actor_uuid, actor_role, action, target_type, target_id, details, created_at)
             VALUES (:actor, :role, :action, :ttype, :tid, :details, :at)'
        );
        $stmt->execute([
            'actor' => $actorUuid,
            'role' => (string) ($actor['role'] ?? 'system'),
            'action' => $action,
            'ttype' => $targetType,
            'tid' => $targetId,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'at' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function recent(PDO $pdo, int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $stmt = $pdo->query("SELECT * FROM admin_audit_log ORDER BY id DESC LIMIT {$limit}");
        return $stmt ? ($stmt->fetchAll() ?: []) : [];
    }
}
