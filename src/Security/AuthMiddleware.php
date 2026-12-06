<?php

declare(strict_types=1);

namespace AmboCMS\Security;

use AmboCMS\Config\Env;
use PDO;

/**
 * Verifies caller identity via Supabase JWT or HMAC-signed demo role token (when APP_ENV=demo).
 */
final class AuthMiddleware
{
    public const VALID_ROLES = ['student', 'teacher', 'hod', 'gender', 'dc', 'president', 'sysadmin'];

    /**
     * Role keys were renamed: `admin` -> `hod` (5 Dec 2026); `committee` -> `asdc` -> `dc`
     * (6 Dec 2026: the Disciplinary Committee now handles staff and students).
     * The old names are still accepted on the way in (old tokens, unmigrated rows)
     * and always come out as the new ones. `admin` must never be reused for another role.
     */
    public static function normalizeRole(string $role): string
    {
        return match (strtolower(trim($role))) {
            'admin' => 'hod',
            'committee', 'asdc' => 'dc',
            default => strtolower(trim($role)),
        };
    }

    /**
     * Resolve the authenticated user from Authorization Bearer JWT or X-Demo-Role header (demo only).
     *
     * @return array{id: string, name: string, role: string, institutional_id: string, department: string}|null
     */
    public static function authenticate(?PDO $pdo = null): ?array
    {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/^Bearer\s+(.+)$/i', $authHeader, $matches)) {
            $jwtClaims = self::verifySupabaseJwt(trim($matches[1]));
            if ($jwtClaims !== null && !empty($jwtClaims['sub'])) {
                return self::loadProfileById((string) $jwtClaims['sub'], $jwtClaims, $pdo);
            }
        }

        if (Env::isDemo()) {
            $demoRole = $_SERVER['HTTP_X_DEMO_ROLE'] ?? '';
            if ($demoRole !== '') {
                return self::demoUser(self::normalizeRole($demoRole));
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function verifySupabaseJwt(string $jwt): ?array
    {
        $secret = Env::get('SUPABASE_JWT_SECRET');
        if ($secret === '') {
            return null;
        }

        $segments = explode('.', $jwt);
        if (count($segments) !== 3) {
            return null;
        }

        [$headerB64, $payloadB64, $sigB64] = $segments;
        $header = json_decode(self::base64UrlDecode($headerB64), true);
        $payload = json_decode(self::base64UrlDecode($payloadB64), true);
        if (!is_array($header) || !is_array($payload)) {
            return null;
        }

        if (($header['alg'] ?? '') !== 'HS256') {
            return null;
        }

        $expectedSig = hash_hmac('sha256', "$headerB64.$payloadB64", $secret, true);
        $actualSig = self::base64UrlDecode($sigB64);
        if (!hash_equals($expectedSig, $actualSig)) {
            return null;
        }

        if (isset($payload['exp']) && time() >= (int) $payload['exp']) {
            return null;
        }

        return $payload;
    }

    /**
     * The profiles table is the only source of a user's role. A deactivated account gets null (401).
     *
     * @param array<string, mixed> $claims
     * @return array{id: string, name: string, role: string, institutional_id: string, department: string}|null
     */
    public static function loadProfileById(string $userId, array $claims, ?PDO $pdo): ?array
    {
        if ($pdo instanceof PDO) {
            $stmt = $pdo->prepare('SELECT * FROM profiles WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $userId]);
            $row = $stmt->fetch();
            if (is_array($row)) {
                if (array_key_exists('is_active', $row) && in_array($row['is_active'], [false, 0, '0', 'f', 'false'], true)) {
                    return null;
                }
                return [
                    'id' => (string) $row['id'],
                    'name' => (string) $row['full_name'],
                    'role' => self::normalizeRole((string) $row['role']),
                    'institutional_id' => (string) ($row['institutional_id'] ?? ''),
                    'department' => (string) ($row['department'] ?? 'Information Technology'),
                ];
            }
        }

        // No profile row (e.g. a brand-new sign-up). Users can edit their own user_metadata
        // in Supabase, so it must never grant a role: they get the least-privileged one.
        $meta = is_array($claims['user_metadata'] ?? null) ? $claims['user_metadata'] : [];
        return [
            'id' => $userId,
            'name' => (string) ($meta['full_name'] ?? $claims['email'] ?? 'University User'),
            'role' => 'student',
            'institutional_id' => (string) ($meta['institutional_id'] ?? ''),
            'department' => (string) ($meta['department'] ?? 'Information Technology'),
        ];
    }

    /**
     * @return array{id: string, name: string, role: string, institutional_id: string, department: string}|null
     */
    public static function demoUser(string $role): ?array
    {
        $demos = [
            'student' => [
                'id' => '00000000-0000-4000-8000-000000000001',
                'name' => 'Abebe Kebede',
                'role' => 'student',
                'institutional_id' => 'ugr/12345/16',
                'department' => 'Information Technology',
            ],
            'teacher' => [
                'id' => '00000000-0000-4000-8000-000000000002',
                'name' => 'Mr. Eyuel',
                'role' => 'teacher',
                'institutional_id' => 'FAC/4891/08',
                'department' => 'Information Technology',
            ],
            'hod' => [
                'id' => '00000000-0000-4000-8000-000000000003',
                'name' => 'Dr. Gemechu',
                'role' => 'hod',
                'institutional_id' => 'HOD/1022/02',
                'department' => 'Information Technology',
            ],
            'gender' => [
                'id' => '00000000-0000-4000-8000-000000000004',
                'name' => 'Sister Aster',
                'role' => 'gender',
                'institutional_id' => 'DIR/5512/03',
                'department' => 'Gender Directorate & Safe Harbor',
            ],
            'dc' => [
                'id' => '00000000-0000-4000-8000-000000000005',
                'name' => 'Dr. Daniel',
                'role' => 'dc',
                'institutional_id' => 'UDC/7710/05',
                'department' => 'Disciplinary Committee',
            ],
            'sysadmin' => [
                'id' => '00000000-0000-4000-8000-000000000007',
                'name' => 'Ato Kebede (ICT)',
                'role' => 'sysadmin',
                'institutional_id' => 'ICT/0007/10',
                'department' => 'ICT Directorate',
            ],
            'president' => [
                'id' => '00000000-0000-4000-8000-000000000006',
                'name' => 'Prof. Bayisa',
                'role' => 'president',
                'institutional_id' => 'EXEC/0001/01',
                'department' => 'Office of the President & Academic Affairs',
            ],
        ];

        return $demos[$role] ?? null;
    }

    private static function base64UrlDecode(string $input): string
    {
        $padded = str_pad(strtr($input, '-_', '+/'), strlen($input) + (4 - strlen($input) % 4) % 4, '=');
        $decoded = base64_decode($padded, true);
        return $decoded === false ? '' : $decoded;
    }
}
