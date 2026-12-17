<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Admin\RoleManager;
use AmboCMS\Auth\SupabaseAuthAdmin;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;

// Accounts and roles. System administrator only; never returns complaint data.
Endpoint::run(['GET', 'POST'], static function ($pdo, $user): array {
    $roles = new RoleManager($pdo);
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        return ['accounts' => $roles->listAccounts($user)];
    }

    $body = JsonResponse::readJsonBody();
    return match ((string) ($body['action'] ?? '')) {
        'create' => ['account' => $roles->createAccount($user, $body, new SupabaseAuthAdmin(new CurlHttpClient()))],
        'change_role' => $roles->changeRole($user, (string) ($body['id'] ?? ''), (string) ($body['role'] ?? ''), (string) ($body['reason'] ?? '')),
        'set_active' => ['account' => $roles->setActive($user, (string) ($body['id'] ?? ''), (bool) ($body['active'] ?? false), (string) ($body['reason'] ?? ''))],
        'update_email' => ['account' => $roles->updateEmail($user, (string) ($body['id'] ?? ''), (string) ($body['email'] ?? ''))],
        default => JsonResponse::error('Unknown action.', 400),
    };
});
