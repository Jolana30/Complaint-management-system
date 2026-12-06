<?php

declare(strict_types=1);

/**
 * Local Windows/Linux CLI Telegram Bot poller (`php scripts/telegram_poll.php`).
 * Use this for local testing without ngrok; in Vercel production, use api/telegram/webhook.php.
 */

require_once dirname(__DIR__) . '/src/autoload.php';

use AmboCMS\Config\Env;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Notifications\TelegramChannel;

$token = Env::get('TELEGRAM_BOT_TOKEN');
if ($token === '') {
    fwrite(STDERR, "TELEGRAM_BOT_TOKEN is not set in .env\n");
    exit(1);
}

$http = new CurlHttpClient();
$pdo = SupabaseDb::isConfigured() ? SupabaseDb::connection() : null;
$channel = new TelegramChannel($http, $pdo);
$offset = 0;

echo "Listening for @AmboCMSBot updates via getUpdates (Ctrl+C to stop)...\n";

while (true) {
    $url = "https://api.telegram.org/bot{$token}/getUpdates?timeout=25&offset={$offset}";
    $res = $http->request('GET', $url, [], null, 30);
    $decoded = json_decode($res['body'], true);

    if (is_array($decoded) && !empty($decoded['ok']) && is_array($decoded['result'])) {
        foreach ($decoded['result'] as $update) {
            $offset = ((int) $update['update_id']) + 1;
            $channel->handleUpdate($update);
        }
    }

    sleep(1);
}
