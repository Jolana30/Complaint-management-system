<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Auth\AccountActivation;
use AmboCMS\Auth\SupabaseAuthAdmin;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Notifications\SmsChannel;
use AmboCMS\Notifications\TelegramChannel;
use AmboCMS\Security\AuthMiddleware;

// Mint a one-time activation code for someone and send it to them.
// Sysadmin for any account; a HoD for their own department's students and teachers.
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
    $delivery = (string) ($body['delivery'] ?? 'sms');
    $http = new CurlHttpClient();

    $activation = new AccountActivation($pdo, new SupabaseAuthAdmin($http));
    $issued = $activation->issueCode($actor, (string) ($body['profile_id'] ?? ''), $delivery);

    $person = $issued['profile'];
    $message = "Ambo University CMS\nYour activation code is {$issued['code']}\n"
        . "Sign in with your ID {$person['institutional_id']} and this code, then choose your own password.\n"
        . 'The code works once and expires in 7 days. Nobody from the university will ever ask you for it.';

    $delivered = true;
    if ($delivery === 'sms') {
        $res = (new SmsChannel($http))->send($person['phone_e164'], $message);
        $delivered = ($res['status'] ?? '') !== 'failed';
    } elseif ($delivery === 'telegram') {
        $res = (new TelegramChannel($http, $pdo))->sendMessage(
            $person['telegram_chat_id'],
            '<b>Ambo University CMS</b>'
            . "\nYour activation code is <code>{$issued['code']}</code>"
            . "\nSign in with your ID <code>{$person['institutional_id']}</code> and this code, then choose your own password."
            . "\nIt works once and expires in 7 days. Nobody from the university will ever ask you for it."
        );
        $delivered = ($res['status'] ?? '') !== 'failed';
    }

    JsonResponse::send([
        'ok' => true,
        'delivered' => $delivered,
        'delivered_to' => $issued['delivered_to'],
        'expires_at' => $issued['expires_at'],
        'person' => ['full_name' => $person['full_name'], 'institutional_id' => $person['institutional_id']],
        // Only handed back when it is meant to be read out in person. For SMS and Telegram
        // it goes to the account's own phone, so whoever issues it never sees it.
        'code' => $delivery === 'screen' ? $issued['code'] : null,
    ]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
