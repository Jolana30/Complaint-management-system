<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Auth\AccountActivation;
use AmboCMS\Auth\SupabaseAuthAdmin;
use AmboCMS\Config\Env;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Notifications\EmailChannel;
use AmboCMS\Notifications\NotificationRenderer;
use AmboCMS\Security\ClientAddress;

// Self-service password reset request.
// Sends a one-time reset code strictly to the account's previously registered email (profiles.email)
// and always returns a generic response to prevent account or email enumeration.
Endpoint::run('POST', static function ($pdo): array {
    $body = JsonResponse::readJsonBody();
    $http = new CurlHttpClient();
    $issued = (new AccountActivation($pdo, new SupabaseAuthAdmin($http)))->requestPasswordReset(
        (string) ($body['institutional_id'] ?? ''),
        ClientAddress::current()
    );

    if (!empty($issued['sent']) && is_array($issued['profile']) && !empty($issued['code'])) {
        $person = $issued['profile'];
        $appUrl = rtrim(Env::get('APP_URL', 'https://ambo-cms.vercel.app'), '/');
        $resetUrl = $appUrl . '/login.html?reset=' . rawurlencode((string) $issued['code'])
            . '&id=' . rawurlencode((string) $person['institutional_id']);

        $message = [
            'subject' => 'Reset your Ambo CMS password',
            'heading' => 'Reset your password',
            'lead' => "Hello {$person['full_name']}, someone asked to reset the password for your Ambo University CMS account ({$person['institutional_id']}).",
            'body' => [
                "Your one-time reset code is: {$issued['code']}",
                'This code works once and expires in 30 minutes.',
            ],
            'details' => [
                'Institutional ID' => $person['institutional_id'],
                'Reset code' => $issued['code'],
            ],
            'next' => 'Use the button below to choose a new password, or enter the reset code on the login page. If you did not ask for this, ignore this email: your password stays the same.',
            'action' => ['label' => 'Choose a new password', 'url' => $resetUrl],
            'footer' => 'You get this email because a password reset was requested for your Ambo University CMS account. If you did not expect it, you can ignore it.',
        ];

        $res = (new EmailChannel($http))->send(
            $person['email'],
            $person['full_name'],
            $message['subject'],
            NotificationRenderer::emailHtml($message),
            NotificationRenderer::emailText($message)
        );
        if (empty($res['ok'])) {
            error_log('[AmboCMS] Password reset email failed for ' . $person['institutional_id'] . ': ' . ($res['error'] ?? 'unknown error'));
        }
    }

    return [
        'message' => 'If this account has a registered email address, a password reset code has been sent to it.',
    ];
}, auth: false);
