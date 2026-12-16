<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Admin\RoleManager;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;

// Role changes waiting for a second system administrator.
Endpoint::run(['GET', 'POST'], static function ($pdo, $user): array {
    $roles = new RoleManager($pdo);
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        return ['requests' => $roles->pendingRequests($user)];
    }

    $body = JsonResponse::readJsonBody();
    $decision = (string) ($body['decision'] ?? '');
    if (!in_array($decision, ['approve', 'reject'], true)) {
        JsonResponse::error('Decision must be approve or reject.', 422);
    }

    return ['request' => $roles->decideRequest($user, (string) ($body['id'] ?? ''), $decision === 'approve', (string) ($body['note'] ?? ''))];
});
