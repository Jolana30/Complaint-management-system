<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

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
    $email = isset($body['email']) ? trim((string) $body['email']) : null;
    SupabaseDb::exec(
        $pdo,
        'UPDATE profiles SET email = COALESCE(:email, email), notify_email = :ne, notify_telegram = :nt WHERE id = :id',
        [
            'email' => $email !== '' ? $email : null,
            'ne' => !empty($body['notify_email']) ? 'true' : 'false',
            'nt' => !empty($body['notify_telegram']) ? 'true' : 'false',
            'id' => $user['id'],
        ]
    );

    return ['message' => 'Notification preferences saved.'];
});
