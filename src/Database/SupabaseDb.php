<?php

declare(strict_types=1);

namespace AmboCMS\Database;

use AmboCMS\Config\Env;
use PDO;
use RuntimeException;

/**
 * Creates a TLS-secured PDO connection to Supabase PostgreSQL via Session Pooler.
 */
final class SupabaseDb
{
    private static ?PDO $instance = null;

    public static function connection(): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        if (!in_array('pgsql', PDO::getAvailableDrivers(), true)) {
            throw new RuntimeException('PHP pdo_pgsql driver is not enabled in this environment.');
        }

        $dbUrl = Env::get('SUPABASE_DB_URL');
        if ($dbUrl === '') {
            throw new RuntimeException('SUPABASE_DB_URL is not configured.');
        }

        $parts = parse_url($dbUrl);
        if ($parts === false || empty($parts['host']) || empty($parts['user'])) {
            throw new RuntimeException('SUPABASE_DB_URL is malformed.');
        }

        $host = $parts['host'];
        $port = $parts['port'] ?? 5432;
        $dbName = ltrim($parts['path'] ?? '/postgres', '/') ?: 'postgres';
        $user = rawurldecode($parts['user']);
        $pass = isset($parts['pass']) ? rawurldecode($parts['pass']) : '';

        $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s;sslmode=require', $host, $port, $dbName);

        self::$instance = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        return self::$instance;
    }

    public static function isConfigured(): bool
    {
        return Env::get('SUPABASE_DB_URL') !== ''
            && in_array('pgsql', PDO::getAvailableDrivers(), true);
    }
}
