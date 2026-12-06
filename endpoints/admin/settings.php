<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AuthMiddleware;

use AmboCMS\Admin\Settings;

// GET: anyone signed in can read the current semester. POST: system administrator sets it.
try {
    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    if ($user === null) {
        JsonResponse::error('Authentication required.', 401);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = JsonResponse::readJsonBody();
        Settings::setCurrentSemester($pdo, $user, (string) ($body['current_semester'] ?? ''));
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        JsonResponse::error('Method not allowed.', 405);
    }
    JsonResponse::send(['ok' => true, 'current_semester' => Settings::currentSemester($pdo)]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
