<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Config\Env;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Notifications\TelegramChannel;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    JsonResponse::error('Method not allowed.', 405);
}

$expectedSecret = Env::get('TELEGRAM_WEBHOOK_SECRET');
if ($expectedSecret !== '') {
    $provided = (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
    if (!hash_equals($expectedSecret, $provided)) {
        JsonResponse::error('Invalid Telegram webhook secret.', 403);
    }
}

try {
    $update = JsonResponse::readJsonBody();
    $pdo = SupabaseDb::isConfigured() ? SupabaseDb::connection() : null;
    $channel = new TelegramChannel(new CurlHttpClient(), $pdo);
    $result = $channel->handleUpdate($update);

    JsonResponse::send([
        'ok' => true,
        'handled' => $result['handled'],
    ]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
