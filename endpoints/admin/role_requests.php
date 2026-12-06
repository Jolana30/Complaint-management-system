<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AuthMiddleware;

use AmboCMS\Admin\RoleManager;

// Role changes waiting for a second system administrator.
try {
    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    if ($user === null) {
        JsonResponse::error('Authentication required.', 401);
    }
    $roles = new RoleManager($pdo);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        JsonResponse::send(['ok' => true, 'requests' => $roles->pendingRequests($user)]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        JsonResponse::error('Method not allowed.', 405);
    }
    $body = JsonResponse::readJsonBody();
    $decision = (string) ($body['decision'] ?? '');
    if (!in_array($decision, ['approve', 'reject'], true)) {
        JsonResponse::error('Decision must be approve or reject.', 422);
    }
    $req = $roles->decideRequest($user, (string) ($body['id'] ?? ''), $decision === 'approve', (string) ($body['note'] ?? ''));
    JsonResponse::send(['ok' => true, 'request' => $req]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
