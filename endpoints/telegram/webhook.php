<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Config\Env;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Notifications\TelegramChannel;

Endpoint::run('POST', static function (): array {
    $expectedSecret = Env::get('TELEGRAM_WEBHOOK_SECRET');
    if (!Env::isDemo() && $expectedSecret === '') {
        JsonResponse::error('Telegram webhook secret is not configured.', 500);
    }
    if ($expectedSecret !== '') {
        $provided = (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
        if (!hash_equals($expectedSecret, $provided)) {
            JsonResponse::error('Invalid Telegram webhook secret.', 403);
        }
    }

    $update = JsonResponse::readJsonBody();
    $pdo = SupabaseDb::isConfigured() ? SupabaseDb::connection() : null;
    $result = (new TelegramChannel(new CurlHttpClient(), $pdo))->handleUpdate($update);

    return ['handled' => $result['handled']];
}, auth: false, db: false);
