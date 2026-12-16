<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Config\Env;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\Endpoint;

Endpoint::run('POST', static function ($pdo, $user): array {
    $token = bin2hex(random_bytes(12));
    $expiresAt = gmdate('Y-m-d\TH:i:s\Z', time() + 600);

    SupabaseDb::insert($pdo, 'telegram_link_tokens', [
        'token' => $token,
        'user_uuid' => $user['id'],
        'expires_at' => $expiresAt,
    ]);

    $botUsername = ltrim(Env::get('TELEGRAM_BOT_USERNAME', 'AmboCMSBot'), '@');
    return [
        'deep_link' => "https://t.me/{$botUsername}?start={$token}",
        'expires_at' => $expiresAt,
    ];
});
