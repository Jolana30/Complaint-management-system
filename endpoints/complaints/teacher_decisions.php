<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AuthMiddleware;
use AmboCMS\Workflow\ComplaintRepository;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    JsonResponse::error('Method not allowed.', 405);
}

try {
    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    if ($user === null) {
        JsonResponse::error('Authentication required.', 401);
    }
    if (!in_array((string) ($user['role'] ?? ''), ['teacher', 'hod'], true)) {
        JsonResponse::error('Only teaching faculty may view their disciplinary decision notices.', 403);
    }

    $repo = new ComplaintRepository($pdo);
    $decisions = $repo->listDisciplinaryDecisionsForTeacher($user);
    JsonResponse::send(['ok' => true, 'decisions' => $decisions]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
