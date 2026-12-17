<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Admin\RoleManager;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;

Endpoint::run(['GET', 'POST'], static function ($pdo, $user): array {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $row = SupabaseDb::findOne(
            $pdo,
            'SELECT email, telegram_username, (telegram_chat_id IS NOT NULL) AS telegram_linked,
                    notify_email, notify_telegram
             FROM profiles WHERE id = :id LIMIT 1',
            ['id' => $user['id']]
        );
        return ['preferences' => $row ?? []];
    }

    $body = JsonResponse::readJsonBody();
    $current = SupabaseDb::findOne(
        $pdo,
        'SELECT email, notify_email, notify_telegram FROM profiles WHERE id = :id LIMIT 1',
        ['id' => $user['id']]
    );
    if ($current === null) {
        JsonResponse::error('Account not found.', 404);
    }

    $nextEmail = array_key_exists('email', $body)
        ? RoleManager::normalizeOptionalEmail((string) ($body['email'] ?? ''))
        : ($current['email'] ?? null);
    $nextNotifyEmail = array_key_exists('notify_email', $body)
        ? !empty($body['notify_email'])
        : SupabaseDb::isActiveFlag($current, 'notify_email');
    $nextNotifyTelegram = array_key_exists('notify_telegram', $body)
        ? !empty($body['notify_telegram'])
        : SupabaseDb::isActiveFlag($current, 'notify_telegram');

    SupabaseDb::update($pdo, 'profiles', [
        'email' => $nextEmail,
        'notify_email' => $nextNotifyEmail ? 'true' : 'false',
        'notify_telegram' => $nextNotifyTelegram ? 'true' : 'false',
    ], ['id' => $user['id']]);

    return [
        'message' => 'Notification preferences saved.',
        'preferences' => [
            'email' => $nextEmail,
            'notify_email' => $nextNotifyEmail,
            'notify_telegram' => $nextNotifyTelegram,
        ],
    ];
});
