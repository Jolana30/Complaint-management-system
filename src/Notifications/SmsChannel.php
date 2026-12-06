<?php

declare(strict_types=1);

namespace AmboCMS\Notifications;

use AmboCMS\Config\Env;
use AmboCMS\Http\HttpClientInterface;

/**
 * Normalizes Ethiopian mobile numbers and dispatches SMS via Africa's Talking Free Sandbox
 * or AfroMessage (free trial test credits / ETB billing).
 */
final class SmsChannel
{
    private SmsProviderInterface $provider;

    public function __construct(HttpClientInterface $http, ?SmsProviderInterface $provider = null)
    {
        if ($provider !== null) {
            $this->provider = $provider;
            return;
        }

        $driver = strtolower(Env::get('SMS_PROVIDER', 'africastalking_sandbox'));
        $this->provider = match ($driver) {
            'afromessage' => new AfroMessageProvider($http),
            'log' => new LogOnlySmsProvider(),
            default => new AfricasTalkingSandboxProvider($http),
        };
    }

    public static function normalizeEthiopianPhone(string $raw): string
    {
        $digits = preg_replace('/[^\d+]/', '', trim($raw)) ?? '';
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '+251')) {
            return $digits;
        }
        if (str_starts_with($digits, '251')) {
            return '+' . $digits;
        }
        if (str_starts_with($digits, '09') || str_starts_with($digits, '07')) {
            return '+251' . substr($digits, 1);
        }
        return $digits;
    }

    /**
     * @return array{ok: bool, status: string, message_id: ?string, error: ?string}
     */
    public function send(string $rawPhone, string $message): array
    {
        $normalized = self::normalizeEthiopianPhone($rawPhone);
        if ($normalized === '') {
            return ['ok' => false, 'status' => 'failed', 'message_id' => null, 'error' => 'Invalid phone number.'];
        }

        $trimmed = mb_substr(trim($message), 0, 160);
        return $this->provider->send($normalized, $trimmed);
    }
}

final class AfroMessageProvider implements SmsProviderInterface
{
    public function __construct(private readonly HttpClientInterface $http)
    {
    }

    public function send(string $phoneE164, string $message): array
    {
        $token = Env::get('AFROMESSAGE_TOKEN');
        if ($token === '') {
            return [
                'ok' => true,
                'status' => 'simulated',
                'message_id' => 'afro-sim-' . bin2hex(random_bytes(4)),
                'error' => null,
            ];
        }

        $payload = [
            'to' => $phoneE164,
            'message' => $message,
        ];
        $identifierId = Env::get('AFROMESSAGE_IDENTIFIER_ID');
        $senderId = Env::get('AFROMESSAGE_SENDER_ID');
        if ($identifierId !== '') {
            $payload['from'] = $identifierId;
        }
        if ($senderId !== '') {
            $payload['sender'] = $senderId;
        }

        $res = $this->http->request('POST', 'https://api.afromessage.com/api/send', [
            'Authorization' => "Bearer {$token}",
            'Content-Type' => 'application/json',
        ], json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 5);

        $decoded = json_decode($res['body'], true);
        if ($res['status'] >= 200 && $res['status'] < 300 && is_array($decoded) && (($decoded['acknowledge'] ?? '') === 'success')) {
            return [
                'ok' => true,
                'status' => 'sent',
                'message_id' => (string) ($decoded['response']['message_id'] ?? ''),
                'error' => null,
            ];
        }

        return [
            'ok' => false,
            'status' => 'failed',
            'message_id' => null,
            'error' => $res['error'] ?: ($res['body'] ?: 'AfroMessage API error'),
        ];
    }
}

final class AfricasTalkingSandboxProvider implements SmsProviderInterface
{
    public function __construct(private readonly HttpClientInterface $http)
    {
    }

    public function send(string $phoneE164, string $message): array
    {
        $apiKey = Env::get('AT_API_KEY');
        $username = Env::get('AT_USERNAME', 'sandbox');
        if ($apiKey === '') {
            return [
                'ok' => true,
                'status' => 'simulated',
                'message_id' => 'at-sim-' . bin2hex(random_bytes(4)),
                'error' => null,
            ];
        }

        $postBody = http_build_query([
            'username' => $username,
            'to' => $phoneE164,
            'message' => $message,
            'from' => Env::get('AT_FROM', 'AmboCMS'),
        ]);

        $res = $this->http->request('POST', 'https://api.sandbox.africastalking.com/version1/messaging', [
            'apiKey' => $apiKey,
            'Accept' => 'application/json',
            'Content-Type' => 'application/x-www-form-urlencoded',
        ], $postBody, 5);

        $decoded = json_decode($res['body'], true);
        if ($res['status'] >= 200 && $res['status'] < 300 && is_array($decoded)) {
            $msgId = (string) ($decoded['SMSMessageData']['Recipients'][0]['messageId'] ?? 'at-sandbox');
            return [
                'ok' => true,
                'status' => 'sent',
                'message_id' => $msgId,
                'error' => null,
            ];
        }

        return [
            'ok' => false,
            'status' => 'failed',
            'message_id' => null,
            'error' => $res['error'] ?: ($res['body'] ?: "Africa's Talking Sandbox error"),
        ];
    }
}

final class LogOnlySmsProvider implements SmsProviderInterface
{
    public function send(string $phoneE164, string $message): array
    {
        return [
            'ok' => true,
            'status' => 'simulated',
            'message_id' => 'log-' . bin2hex(random_bytes(4)),
            'error' => null,
        ];
    }
}
