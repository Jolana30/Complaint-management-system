<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Auth\AccountActivation;
use AmboCMS\Auth\SupabaseAuthAdmin;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;

// Swap an expiring token for a fresh one; re-reads profile so deactivated accounts stop at next refresh.
Endpoint::run('POST', static function (): array {
    $body = JsonResponse::readJsonBody();
    $refreshToken = (string) ($body['refresh_token'] ?? '');
    if ($refreshToken === '') {
        JsonResponse::error('Please sign in again.', 401);
    }

    $session = (new SupabaseAuthAdmin(new CurlHttpClient()))->refresh($refreshToken);
    if ($session === null) {
        JsonResponse::error('Please sign in again.', 401);
    }

    $pdo = SupabaseDb::connection();
    $profile = SupabaseDb::findOne($pdo, 'SELECT * FROM profiles WHERE auth_user_id = :id LIMIT 1', ['id' => $session['user_id']]);
    if ($profile === null || !SupabaseDb::isActiveFlag($profile)) {
        JsonResponse::error('This account is no longer active.', 401);
    }

    return [
        'session' => $session,
        'user' => AccountActivation::publicUser($profile),
    ];
}, auth: false, db: false);
