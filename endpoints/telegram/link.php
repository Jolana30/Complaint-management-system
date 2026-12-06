<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Config\Env;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AuthMiddleware;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    JsonResponse::error('Method not allowed.', 405);
}

try {
    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    if ($user === null) {
        JsonResponse::error('Authentication required.', 401);
    }

    $token = bin2hex(random_bytes(12));
    $expiresAt = gmdate('Y-m-d\TH:i:s\Z', time() + 600);

    $stmt = $pdo->prepare(
        'INSERT INTO telegram_link_tokens (token, user_uuid, expires_at) VALUES (:tok, :uid, :exp)'
    );
    $stmt->execute([
        'tok' => $token,
        'uid' => $user['id'],
        'exp' => $expiresAt,
    ]);

    $botUsername = ltrim(Env::get('TELEGRAM_BOT_USERNAME', 'AmboCMSBot'), '@');
    JsonResponse::send([
        'ok' => true,
        'deep_link' => "https://t.me/{$botUsername}?start={$token}",
        'expires_at' => $expiresAt,
    ]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
