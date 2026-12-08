<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Auth\AccountActivation;
use AmboCMS\Auth\SupabaseAuthAdmin;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Notifications\EmailChannel;
use AmboCMS\Notifications\TelegramChannel;
use AmboCMS\Security\AuthMiddleware;

// Issue or reset a temporary password for a user (shown on screen for paper, or sent via email/Telegram).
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
    $deliveryError = null;
    if ($delivery === 'telegram') {
        $res = (new TelegramChannel($http, $pdo))->sendMessage(
            $person['telegram_chat_id'],
            '<b>Ambo University CMS</b>'
            . "\nYour institutional ID: <code>{$person['institutional_id']}</code>"
            . "\nYour temporary password: <code>{$issued['password']}</code>"
            . "\nSign in with these credentials. You will be prompted to set a new personal password immediately."
        );
        $delivered = ($res['status'] ?? '') !== 'failed';
    } elseif ($delivery === 'email') {
        $safeName = htmlspecialchars($person['full_name'], ENT_QUOTES, 'UTF-8');
        $safeId = htmlspecialchars($person['institutional_id'], ENT_QUOTES, 'UTF-8');
        $safePwd = htmlspecialchars($issued['password'], ENT_QUOTES, 'UTF-8');
        $html = "<p>Hello {$safeName},</p>"
            . '<p>A temporary password has been issued for your <strong>Ambo University CMS</strong> account:</p>'
            . "<p><strong>Institutional ID:</strong> <code>{$safeId}</code><br>"
            . "<strong>Temporary password:</strong> <code>{$safePwd}</code></p>"
            . '<p>Sign in with these credentials. You will be required to choose a new personal password immediately upon signing in.</p>';
        $text = "Hello {$person['full_name']},\n\n"
            . "A temporary password has been issued for your Ambo University CMS account:\n"
            . "Institutional ID: {$person['institutional_id']}\n"
            . "Temporary password: {$issued['password']}\n\n"
            . 'Sign in with these credentials. You will be required to choose a new personal password immediately upon signing in.';

        $res = (new EmailChannel($http))->send(
            $person['email'],
            $person['full_name'],
            'Ambo University CMS — Temporary Password',
            $html,
            $text
        );
        $delivered = (bool) ($res['ok'] ?? false);
        if (!$delivered) {
            $deliveryError = $res['error'] ?? 'Could not send email.';
        }
    }

    JsonResponse::send([
        'ok' => true,
        'delivered' => $delivered,
        'delivered_to' => $issued['delivered_to'],
        'delivery_error' => $deliveryError,
        'person' => ['full_name' => $person['full_name'], 'institutional_id' => $person['institutional_id']],
        'password' => $delivery === 'screen' ? $issued['password'] : null,
    ]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
