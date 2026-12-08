<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Auth\AccountActivation;
use AmboCMS\Auth\SupabaseAuthAdmin;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AuthMiddleware;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    JsonResponse::error('Method not allowed.', 405);
}

try {
    $pdo = SupabaseDb::connection();
    $actor = AuthMiddleware::authenticate($pdo);
    if ($actor === null) {
        JsonResponse::error('Authentication required.', 401);
    }

    $body = JsonResponse::readJsonBody();
    $newPassword = (string) ($body['new_password'] ?? '');
    $currentPassword = isset($body['current_password']) ? (string) $body['current_password'] : null;

    $activation = new AccountActivation($pdo, new SupabaseAuthAdmin(new CurlHttpClient()));
    $result = $activation->changePassword($actor, $newPassword, $currentPassword);

    JsonResponse::send(['ok' => true] + $result);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
