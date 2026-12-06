<?php

declare(strict_types=1);

namespace AmboCMS\Auth;

use AmboCMS\Config\Env;
use AmboCMS\Http\HttpClientInterface;
use RuntimeException;

/**
 * The parts of Supabase Auth this system uses.
 *
 * Passwords are Supabase's business: they are hashed and stored there, never in our own
 * schema, and never written to a log. This class only ever holds one in memory long enough
 * to pass it on.
 */
final class SupabaseAuthAdmin implements AuthDirectory
{
    public function __construct(private readonly HttpClientInterface $http)
    {
    }

    /**
     * The address Supabase Auth knows a person by. Nobody sees or types it: people sign in
     * with their institutional ID. The domain is in the .invalid reserved space, so mail can
     * never be sent there by accident, and the short digest keeps two IDs that differ only in
     * punctuation (ugr/12345/16 and ugr-12345-16) from colliding.
     */
    public static function authEmailFor(string $institutionalId): string
    {
        $normalized = strtolower(trim($institutionalId));
        $slug = trim((string) preg_replace('/\.+/', '.', (string) preg_replace('/[^a-z0-9]+/', '.', $normalized)), '.');
        if ($slug === '') {
            $slug = 'user';
        }
        $digest = substr(hash('sha256', $normalized), 0, 6);
        $domain = Env::get('AUTH_EMAIL_DOMAIN', 'users.ambo-cms.invalid');
        return "{$slug}.{$digest}@{$domain}";
    }

    /**
     * Create the login for a new account and return its user id. The profile row must then
     * be created with that same id: everything in the system keys off it.
     *
     * @param array<string, string> $metadata
     */
    public function createUser(string $email, string $password, array $metadata = []): string
    {
        $res = $this->call('POST', '/admin/users', $this->serviceKey(), [
            'email' => $email,
            'password' => $password,
            // Nothing is ever sent to these addresses, so there is no confirmation to wait for.
            'email_confirm' => true,
            // The role is deliberately absent: profiles is the only place a role is read from.
            'user_metadata' => $metadata,
        ]);

        $id = (string) ($res['id'] ?? '');
        if ($id === '') {
            throw new RuntimeException('Supabase did not return a user id.');
        }
        return $id;
    }

    public function setPassword(string $userId, string $password): void
    {
        $this->call('PUT', '/admin/users/' . rawurlencode($userId), $this->serviceKey(), ['password' => $password]);
    }

    /**
     * Exchange an address and password for a session. Returns null when the pair is wrong,
     * and throws only when Supabase itself is unreachable or misconfigured, so a caller can
     * tell "wrong password" apart from "the login service is down".
     *
     * @return array{access_token: string, refresh_token: string, expires_at: int, user_id: string}|null
     */
    public function signIn(string $email, string $password): ?array
    {
        $publicKey = Env::get('SUPABASE_ANON_KEY');
        if ($publicKey === '') {
            throw new RuntimeException('SUPABASE_ANON_KEY is not configured.');
        }

        $url = $this->baseUrl() . '/token?grant_type=password';
        $res = $this->http->request('POST', $url, [
            'apikey' => $publicKey,
            'Authorization' => "Bearer {$publicKey}",
            'Content-Type' => 'application/json',
        ], json_encode(['email' => $email, 'password' => $password], JSON_THROW_ON_ERROR), 8);

        if ($res['status'] === 400 || $res['status'] === 401) {
            return null;
        }
        if ($res['status'] < 200 || $res['status'] >= 300) {
            throw new RuntimeException('The login service is unavailable (HTTP ' . $res['status'] . ').');
        }

        $body = json_decode((string) $res['body'], true);
        if (!is_array($body) || empty($body['access_token'])) {
            throw new RuntimeException('The login service returned an unexpected response.');
        }

        return [
            'access_token' => (string) $body['access_token'],
            'refresh_token' => (string) ($body['refresh_token'] ?? ''),
            'expires_at' => time() + (int) ($body['expires_in'] ?? 3600),
            'user_id' => (string) ($body['user']['id'] ?? ''),
        ];
    }

    /**
     * Swap a refresh token for a fresh pair. Null when it has expired or been withdrawn,
     * which means the person has to sign in again.
     *
     * @return array{access_token: string, refresh_token: string, expires_at: int, user_id: string}|null
     */
    public function refresh(string $refreshToken): ?array
    {
        $publicKey = Env::get('SUPABASE_ANON_KEY');
        if ($publicKey === '') {
            throw new RuntimeException('SUPABASE_ANON_KEY is not configured.');
        }

        $res = $this->http->request('POST', $this->baseUrl() . '/token?grant_type=refresh_token', [
            'apikey' => $publicKey,
            'Authorization' => "Bearer {$publicKey}",
            'Content-Type' => 'application/json',
        ], json_encode(['refresh_token' => $refreshToken], JSON_THROW_ON_ERROR), 8);

        if ($res['status'] === 400 || $res['status'] === 401) {
            return null;
        }
        if ($res['status'] < 200 || $res['status'] >= 300) {
            throw new RuntimeException('The login service is unavailable (HTTP ' . $res['status'] . ').');
        }

        $body = json_decode((string) $res['body'], true);
        if (!is_array($body) || empty($body['access_token'])) {
            return null;
        }

        return [
            'access_token' => (string) $body['access_token'],
            'refresh_token' => (string) ($body['refresh_token'] ?? $refreshToken),
            'expires_at' => time() + (int) ($body['expires_in'] ?? 3600),
            'user_id' => (string) ($body['user']['id'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, string $key, array $payload): array
    {
        $res = $this->http->request($method, $this->baseUrl() . $path, [
            'apikey' => $key,
            'Authorization' => "Bearer {$key}",
            'Content-Type' => 'application/json',
        ], json_encode($payload, JSON_THROW_ON_ERROR), 8);

        if ($res['status'] < 200 || $res['status'] >= 300) {
            // The body can quote the submitted password back, so it is not repeated here.
            throw new RuntimeException('Supabase Auth rejected the request (HTTP ' . $res['status'] . ').');
        }

        $decoded = json_decode((string) $res['body'], true);
        return is_array($decoded) ? $decoded : [];
    }

    private function baseUrl(): string
    {
        $base = rtrim(Env::get('SUPABASE_URL'), '/');
        if ($base === '') {
            throw new RuntimeException('SUPABASE_URL is not configured.');
        }
        return $base . '/auth/v1';
    }

    private function serviceKey(): string
    {
        $key = Env::get('SUPABASE_SERVICE_ROLE_KEY');
        if ($key === '') {
            throw new RuntimeException('SUPABASE_SERVICE_ROLE_KEY is not configured.');
        }
        return $key;
    }
}
