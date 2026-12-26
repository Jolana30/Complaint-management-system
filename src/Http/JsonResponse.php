<?php

declare(strict_types=1);

namespace AmboCMS\Http;

/**
 * Consistent JSON HTTP response and request body helpers for PHP API endpoints.
 */
final class JsonResponse
{
    /**
     * @param array<string, mixed> $payload
     */
    public static function send(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function error(string $message, int $status = 400, array $extra = []): never
    {
        self::send(array_merge(['ok' => false, 'error' => $message], $extra), $status);
    }

    /**
     * Turn an exception into a response without leaking internals.
     * Only DomainException with a 4xx code carries a message written for users;
     * everything else is logged server-side and answered with a generic 500.
     */
    public static function fromThrowable(\Throwable $e): never
    {
        $code = (int) $e->getCode();
        if ($e instanceof \DomainException && $code >= 400 && $code < 500) {
            self::error($e->getMessage(), $code);
        }
        error_log('[AmboCMS] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        self::error('Something went wrong on our side. Please try again.', 500);
    }

    /**
     * @return array<string, mixed>
     */
    public static function readJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            self::error('Invalid JSON request payload.', 400);
        }
        return $decoded;
    }
}
