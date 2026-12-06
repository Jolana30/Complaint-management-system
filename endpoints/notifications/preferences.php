<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Notifications\SmsChannel;
use AmboCMS\Security\AuthMiddleware;

try {
    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    if ($user === null) {
        JsonResponse::error('Authentication required.', 401);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->prepare(
            'SELECT email, phone_e164, telegram_username, (telegram_chat_id IS NOT NULL) AS telegram_linked,
                    notify_email, notify_sms, notify_telegram
             FROM profiles WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $user['id']]);
        $row = $stmt->fetch() ?: [];
        JsonResponse::send(['ok' => true, 'preferences' => $row]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = JsonResponse::readJsonBody();
        $phoneRaw = trim((string) ($body['phone_e164'] ?? ''));
        $phone = $phoneRaw !== '' ? SmsChannel::normalizeEthiopianPhone($phoneRaw) : null;
        $email = isset($body['email']) ? trim((string) $body['email']) : null;

        $stmt = $pdo->prepare(
            'UPDATE profiles
             SET phone_e164 = COALESCE(:phone, phone_e164),
                 email = COALESCE(:email, email),
                 notify_email = :ne,
                 notify_sms = :ns,
                 notify_telegram = :nt
             WHERE id = :id'
        );
        $stmt->execute([
            'phone' => $phone,
            'email' => $email !== '' ? $email : null,
            'ne' => !empty($body['notify_email']) ? 'true' : 'false',
            'ns' => !empty($body['notify_sms']) ? 'true' : 'false',
            'nt' => !empty($body['notify_telegram']) ? 'true' : 'false',
            'id' => $user['id'],
        ]);

        JsonResponse::send(['ok' => true, 'message' => 'Notification preferences saved.']);
    }

    JsonResponse::error('Method not allowed.', 405);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
