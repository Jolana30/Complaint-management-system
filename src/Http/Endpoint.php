<?php

declare(strict_types=1);

namespace AmboCMS\Http;

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Security\AuthMiddleware;
use PDO;

/**
 * Shared HTTP wrapper for API endpoints: method validation, DB/auth setup, and exception mapping.
 */
final class Endpoint
{
    /**
     * @param string|array<int, string>|null $methods Allowed HTTP method(s), or null to skip check
     * @param callable(?PDO, ?array<string, mixed>): mixed $handler
     */
    public static function run(string|array|null $methods, callable $handler, bool $auth = true, bool $db = true): never
    {
        if ($methods !== null && !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', (array) $methods, true)) {
            JsonResponse::error('Method not allowed.', 405);
        }

        try {
            $pdo = $db ? SupabaseDb::connection() : null;
            $user = null;
            if ($auth && $pdo !== null) {
                $user = AuthMiddleware::authenticate($pdo);
                if ($user === null) {
                    JsonResponse::error('Authentication required.', 401);
                }
            }

            $result = $handler($pdo, $user);
            if (is_array($result)) {
                JsonResponse::send(array_key_exists('ok', $result) ? $result : ['ok' => true] + $result);
            }
            JsonResponse::send(['ok' => true]);
        } catch (\Throwable $e) {
            JsonResponse::fromThrowable($e);
        }
    }
}
