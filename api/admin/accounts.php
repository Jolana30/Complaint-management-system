<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AuthMiddleware;

use AmboCMS\Admin\RoleManager;
use AmboCMS\Admin\SupabaseAccountProvisioner;
use AmboCMS\Http\CurlHttpClient;

// Accounts and roles. System administrator only; never returns complaint data.
try {
    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    if ($user === null) {
        JsonResponse::error('Authentication required.', 401);
    }
    $roles = new RoleManager($pdo);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        JsonResponse::send(['ok' => true, 'accounts' => $roles->listAccounts($user)]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        JsonResponse::error('Method not allowed.', 405);
    }

    $body = JsonResponse::readJsonBody();
    $action = (string) ($body['action'] ?? '');
    $result = match ($action) {
        'create' => ['account' => $roles->createAccount($user, $body, new SupabaseAccountProvisioner(new CurlHttpClient()))],
        'change_role' => $roles->changeRole($user, (string) ($body['id'] ?? ''), (string) ($body['role'] ?? ''), (string) ($body['reason'] ?? '')),
        'set_active' => ['account' => $roles->setActive($user, (string) ($body['id'] ?? ''), (bool) ($body['active'] ?? false), (string) ($body['reason'] ?? ''))],
        default => JsonResponse::error('Unknown action.', 400),
    };
    JsonResponse::send(['ok' => true] + $result);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
