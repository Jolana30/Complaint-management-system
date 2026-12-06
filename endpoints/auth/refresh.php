<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Auth\AccountActivation;
use AmboCMS\Auth\SupabaseAuthAdmin;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\JsonResponse;

// Swap an expiring token for a fresh one, so a long sitting with a case file does not
// end in a lost draft. The profile is read again each time, so an account deactivated
// mid-session stops working at the next refresh rather than at the end of the hour.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    JsonResponse::error('Method not allowed.', 405);
}

try {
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
    $stmt = $pdo->prepare('SELECT * FROM profiles WHERE auth_user_id = :id LIMIT 1');
    $stmt->execute(['id' => $session['user_id']]);
    $profile = $stmt->fetch();

    $deactivated = is_array($profile)
        && array_key_exists('is_active', $profile)
        && in_array($profile['is_active'], [false, 0, '0', 'f', 'false'], true);

    if (!is_array($profile) || $deactivated) {
        JsonResponse::error('This account is no longer active.', 401);
    }

    JsonResponse::send([
        'ok' => true,
        'session' => $session,
        'user' => AccountActivation::publicUser($profile),
    ]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
