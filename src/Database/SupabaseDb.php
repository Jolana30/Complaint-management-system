<?php

declare(strict_types=1);

namespace AmboCMS\Database;

use AmboCMS\Config\Env;
use InvalidArgumentException;
use PDO;
use PDOStatement;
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

    /** Execute raw SQL (when $params is empty) or a prepared statement with bound values. */
    public static function exec(PDO $pdo, string $sql, array $params = []): PDOStatement
    {
        if ($params === []) {
            $stmt = $pdo->query($sql);
            if ($stmt === false) {
                throw new RuntimeException('Database query failed.');
            }
            return $stmt;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /** @return array<string, mixed>|null */
    public static function findOne(PDO $pdo, string $sql, array $params = []): ?array
    {
        $row = self::exec($pdo, $sql, $params)->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public static function fetchAll(PDO $pdo, string $sql, array $params = []): array
    {
        return self::exec($pdo, $sql, $params)->fetchAll() ?: [];
    }

    /**
     * Insert one row with named bound parameters.
     *
     * @param array<string, mixed> $data
     * @param array<string, string> $rawSql Trusted SQL keywords such as ['submitted_date' => 'current_date']
     * @return array<string, mixed>|null
     */
    public static function insert(PDO $pdo, string $table, array $data, string $returning = '', array $rawSql = []): ?array
    {
        $table = self::ident($table);
        $cols = [];
        $vals = [];
        $params = [];
        foreach ($data as $col => $val) {
            $c = self::ident((string) $col);
            $cols[] = $c;
            $vals[] = ":{$c}";
            $params[$c] = $val;
        }
        foreach ($rawSql as $col => $expr) {
            $c = self::ident((string) $col);
            $cols[] = $c;
            $vals[] = self::safeSqlExpr((string) $expr);
        }
        if ($cols === []) {
            throw new InvalidArgumentException('Insert requires at least one column.');
        }
        $sql = sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, implode(', ', $cols), implode(', ', $vals));
        if ($returning !== '') {
            $row = self::exec($pdo, $sql . ' RETURNING ' . self::ident($returning), $params)->fetch();
            return is_array($row) ? $row : null;
        }
        self::exec($pdo, $sql, $params);
        return null;
    }

    /**
     * Update rows matching simple column equality filters (pass null for `IS NULL`).
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $where
     */
    public static function update(PDO $pdo, string $table, array $data, array $where): int
    {
        $table = self::ident($table);
        if ($data === [] || $where === []) {
            throw new InvalidArgumentException('Update requires data and a non-empty WHERE clause.');
        }
        $sets = [];
        $params = [];
        $i = 0;
        foreach ($data as $col => $val) {
            $c = self::ident((string) $col);
            $p = 'u' . $i++;
            $sets[] = "{$c} = :{$p}";
            $params[$p] = $val;
        }
        [$whereSql, $whereParams] = self::buildWhere($where);
        return self::exec($pdo, "UPDATE {$table} SET " . implode(', ', $sets) . " WHERE {$whereSql}", $params + $whereParams)->rowCount();
    }

    /**
     * Delete rows matching simple column equality filters (pass null for `IS NULL`).
     *
     * @param array<string, mixed> $where
     */
    public static function deleteWhere(PDO $pdo, string $table, array $where): int
    {
        $table = self::ident($table);
        if ($where === []) {
            throw new InvalidArgumentException('Delete requires a non-empty WHERE clause.');
        }
        [$whereSql, $params] = self::buildWhere($where);
        return self::exec($pdo, "DELETE FROM {$table} WHERE {$whereSql}", $params)->rowCount();
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public static function transaction(PDO $pdo, callable $fn): mixed
    {
        $nested = $pdo->inTransaction();
        if (!$nested) {
            $pdo->beginTransaction();
        }
        try {
            $result = $fn();
            if (!$nested) {
                $pdo->commit();
            }
            return $result;
        } catch (\Throwable $e) {
            if (!$nested && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * True unless an account's active flag explicitly evaluates to false/0/'0'/'f'/'false'.
     *
     * @param array<string, mixed> $row
     */
    public static function isActiveFlag(array $row, string $column = 'is_active'): bool
    {
        return !array_key_exists($column, $row)
            || $row[$column] === null
            || !in_array($row[$column], [false, 0, '0', 'f', 'false'], true);
    }

    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private static function buildWhere(array $where): array
    {
        $clauses = [];
        $params = [];
        $i = 0;
        foreach ($where as $col => $val) {
            $c = self::ident((string) $col);
            if ($val === null) {
                $clauses[] = "{$c} IS NULL";
            } else {
                $p = 'w' . $i++;
                $clauses[] = "{$c} = :{$p}";
                $params[$p] = $val;
            }
        }
        return [implode(' AND ', $clauses), $params];
    }

    private static function ident(string $name): string
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $name) !== 1) {
            throw new InvalidArgumentException("Invalid SQL identifier: {$name}");
        }
        return $name;
    }

    private static function safeSqlExpr(string $expr): string
    {
        return match ($expr) {
            'current_date', 'now()', 'true', 'false' => $expr,
            default => throw new InvalidArgumentException("Unsupported SQL expression: {$expr}"),
        };
    }
}
