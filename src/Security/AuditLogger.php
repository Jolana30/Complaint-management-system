<?php

declare(strict_types=1);

namespace AmboCMS\Security;

use AmboCMS\Database\SupabaseDb;
use PDO;

/**
 * Tamper-evident SHA-256 hash-chained audit logger for complaint timeline events.
 */
final class AuditLogger
{
    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    public static function computeEntryHash(
        string $prevHash,
        string $complaintId,
        string $actorRole,
        string $title,
        string $description,
        string $timestamp
    ): string {
        $canonical = implode('|', [
            $prevHash,
            $complaintId,
            $actorRole,
            $title,
            $description,
            $timestamp,
        ]);

        return hash('sha256', $canonical);
    }

    /**
     * Append a hash-chained event to `complaint_timeline`.
     */
    public static function append(
        PDO $pdo,
        string $complaintId,
        ?string $actorUuid,
        string $actorRole,
        string $title,
        string $description
    ): string {
        $prevRow = SupabaseDb::findOne(
            $pdo,
            'SELECT entry_hash FROM complaint_timeline WHERE complaint_id = :cid ORDER BY id DESC LIMIT 1',
            ['cid' => $complaintId]
        );
        $prevHash = $prevRow !== null && !empty($prevRow['entry_hash'])
            ? (string) $prevRow['entry_hash']
            : self::GENESIS_HASH;

        $timestamp = gmdate('Y-m-d\TH:i:s\Z');
        $entryHash = self::computeEntryHash($prevHash, $complaintId, $actorRole, $title, $description, $timestamp);

        SupabaseDb::insert($pdo, 'complaint_timeline', [
            'complaint_id' => $complaintId,
            'actor_uuid' => $actorUuid,
            'actor_role' => $actorRole,
            'title' => $title,
            'description' => $description,
            'prev_hash' => $prevHash,
            'entry_hash' => $entryHash,
            'created_at' => $timestamp,
        ]);

        return $entryHash;
    }

    /**
     * Verify integrity of an ordered array of timeline entries.
     *
     * @param array<int, array<string, mixed>> $entries
     */
    public static function verifyChain(array $entries): bool
    {
        $expectedPrev = self::GENESIS_HASH;
        foreach ($entries as $entry) {
            $prev = (string) ($entry['prev_hash'] ?? '');
            $actual = (string) ($entry['entry_hash'] ?? '');
            if ($prev !== $expectedPrev) {
                return false;
            }
            $recomputed = self::computeEntryHash(
                $prev,
                (string) ($entry['complaint_id'] ?? ''),
                (string) ($entry['actor_role'] ?? ''),
                (string) ($entry['title'] ?? ''),
                (string) ($entry['description'] ?? ''),
                (string) ($entry['created_at'] ?? '')
            );
            if (!hash_equals($recomputed, $actual)) {
                return false;
            }
            $expectedPrev = $actual;
        }
        return true;
    }
}
