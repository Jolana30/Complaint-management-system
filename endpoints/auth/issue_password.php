<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Auth\AccountActivation;
use AmboCMS\Auth\SupabaseAuthAdmin;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Notifications\TelegramChannel;
use AmboCMS\Security\AuthMiddleware;

// Issue or reset a temporary password for a user (to print on their paper or send via Telegram).
// On next login, the user is forced to change this password via a popup.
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
    $delivery = (string) ($body['delivery'] ?? 'screen');
    $http = new CurlHttpClient();

    $activation = new AccountActivation($pdo, new SupabaseAuthAdmin($http));
    $issued = $activation->issueTemporaryPassword($actor, (string) ($body['profile_id'] ?? ''), $delivery);

    $person = $issued['profile'];
    $delivered = true;
    if ($delivery === 'telegram') {
        $res = (new TelegramChannel($http, $pdo))->sendMessage(
            $person['telegram_chat_id'],
            '<b>Ambo University CMS</b>'
            . "\nYour institutional ID: <code>{$person['institutional_id']}</code>"
            . "\nYour temporary password: <code>{$issued['password']}</code>"
            . "\nSign in with these credentials. You will be prompted to set a new personal password immediately."
        );
        $delivered = ($res['status'] ?? '') !== 'failed';
    }

    JsonResponse::send([
        'ok' => true,
        'delivered' => $delivered,
        'delivered_to' => $issued['delivered_to'],
        'person' => ['full_name' => $person['full_name'], 'institutional_id' => $person['institutional_id']],
        'password' => $delivery === 'screen' ? $issued['password'] : null,
    ]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
