<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AuthMiddleware;

use AmboCMS\Roster\RosterRepository;

// POST {action: "add", department, semester, course_code, course_name, section, teacher_staff_id}
// POST {action: "remove", id}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    JsonResponse::error('Method not allowed.', 405);
}
try {
    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    if ($user === null) {
        JsonResponse::error('Authentication required.', 401);
    }
    $body = JsonResponse::readJsonBody();
    $repo = new RosterRepository($pdo);
    if (($body['action'] ?? '') === 'remove') {
        $repo->removeEntry($user, (string) ($body['id'] ?? ''));
        JsonResponse::send(['ok' => true]);
    }
    if (($body['action'] ?? '') === 'add') {
        $entry = $repo->addEntry($user, trim((string) ($body['department'] ?? '')), trim((string) ($body['semester'] ?? '')), $body);
        JsonResponse::send(['ok' => true, 'entry' => $entry], 201);
    }
    JsonResponse::error('Unknown action.', 400);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
