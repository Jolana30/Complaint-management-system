<?php

declare(strict_types=1);

namespace AmboCMS\Notifications;

/**
 * Contract for SMS provider adapters (Africa's Talking Sandbox, AfroMessage, or log-only).
 */
interface SmsProviderInterface
{
    /**
     * @return array{ok: bool, status: string, message_id: ?string, error: ?string}
     */
    public function send(string $phoneE164, string $message): array;
}
