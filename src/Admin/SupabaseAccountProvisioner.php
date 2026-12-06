<?php

declare(strict_types=1);

namespace AmboCMS\Admin;

use AmboCMS\Config\Env;
use AmboCMS\Http\HttpClientInterface;
use RuntimeException;

/**
 * Sends a Supabase Auth invitation (the person sets their own password from the email).
 * The role is never put in the login token's metadata: the profiles table holds it.
 */
final class SupabaseAccountProvisioner implements AccountProvisioner
{
    public function __construct(private readonly HttpClientInterface $http)
    {
    }

    public function invite(string $email, array $profile): string
    {
        $baseUrl = rtrim(Env::get('SUPABASE_URL'), '/');
        $serviceKey = Env::get('SUPABASE_SERVICE_ROLE_KEY');
        if ($baseUrl === '' || $serviceKey === '') {
            throw new RuntimeException('Supabase credentials are not configured.');
        }

        $res = $this->http->request('POST', "{$baseUrl}/auth/v1/invite", [
            'Authorization' => "Bearer {$serviceKey}",
            'apikey' => $serviceKey,
            'Content-Type' => 'application/json',
        ], json_encode([
            'email' => $email,
            'data' => ['full_name' => $profile['full_name'] ?? ''],
        ], JSON_THROW_ON_ERROR));

        $decoded = json_decode((string) $res['body'], true);
        if ($res['status'] < 200 || $res['status'] >= 300 || !is_array($decoded) || empty($decoded['id'])) {
            throw new RuntimeException('Supabase invite failed: HTTP ' . $res['status']);
        }
        return (string) $decoded['id'];
    }
}
