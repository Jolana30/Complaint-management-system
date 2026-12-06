<?php

declare(strict_types=1);

namespace AmboCMS\Http;

/**
 * Minimal HTTP client abstraction over cURL so notification & Supabase Storage
 * calls can be cleanly mocked in unit tests.
 */
interface HttpClientInterface
{
    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string, error: ?string}
     */
    public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 6): array;
}
