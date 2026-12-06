<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AuthMiddleware;

use AmboCMS\Admin\AdminLog;

// Administrative log: system administrators, and the President for oversight.
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    JsonResponse::error('Method not allowed.', 405);
}
try {
    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    if ($user === null) {
        JsonResponse::error('Authentication required.', 401);
    }
    if (!in_array($user['role'], ['sysadmin', 'president'], true)) {
        JsonResponse::error('Not allowed.', 403);
    }
    JsonResponse::send(['ok' => true, 'entries' => AdminLog::recent($pdo, (int) ($_GET['limit'] ?? 100))]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
