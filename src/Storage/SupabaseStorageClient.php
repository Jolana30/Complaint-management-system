<?php

declare(strict_types=1);

namespace AmboCMS\Storage;

use AmboCMS\Config\Env;
use AmboCMS\Http\HttpClientInterface;
use RuntimeException;

/**
 * Generates short-lived signed upload & download URLs for Supabase Private Storage.
 */
final class SupabaseStorageClient
{
    public function __construct(private readonly HttpClientInterface $http)
    {
    }

    /**
     * Request a signed upload URL from Supabase Storage (`POST /storage/v1/object/upload/sign/{bucket}/{path}`).
     *
     * @return array{signed_url: string, storage_path: string}
     */
    public function createSignedUploadUrl(string $complaintId, string $filename): array
    {
        $baseUrl = rtrim(Env::get('SUPABASE_URL'), '/');
        $serviceKey = Env::get('SUPABASE_SERVICE_ROLE_KEY');
        $bucket = Env::get('SUPABASE_STORAGE_BUCKET', 'complaint-evidence');

        if ($baseUrl === '' || $serviceKey === '') {
            throw new RuntimeException('Supabase Storage credentials are not configured.');
        }

        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($filename)) ?: 'evidence.bin';
        $storagePath = sprintf('%s/%s-%s', $complaintId, gmdate('YmdHis'), $safeName);
        $endpoint = "{$baseUrl}/storage/v1/object/upload/sign/{$bucket}/{$storagePath}";

        $res = $this->http->request('POST', $endpoint, [
            'Authorization' => "Bearer {$serviceKey}",
            'apikey' => $serviceKey,
            'Content-Type' => 'application/json',
        ], '{}');

        if ($res['status'] < 200 || $res['status'] >= 300) {
            throw new RuntimeException('Failed to create Supabase signed upload URL: ' . ($res['error'] ?: $res['body']));
        }

        $decoded = json_decode($res['body'], true);
        $urlPath = is_array($decoded) ? (string) ($decoded['url'] ?? $decoded['signedURL'] ?? '') : '';
        if ($urlPath === '') {
            throw new RuntimeException('Supabase Storage returned an empty upload URL.');
        }

        $fullSignedUrl = str_starts_with($urlPath, 'http') ? $urlPath : "{$baseUrl}/storage/v1{$urlPath}";
        return [
            'signed_url' => $fullSignedUrl,
            'storage_path' => $storagePath,
        ];
    }

    /**
     * Request a 60-second signed download URL for an authorized user.
     */
    public function createSignedDownloadUrl(string $storagePath, int $expiresInSeconds = 60): string
    {
        $baseUrl = rtrim(Env::get('SUPABASE_URL'), '/');
        $serviceKey = Env::get('SUPABASE_SERVICE_ROLE_KEY');
        $bucket = Env::get('SUPABASE_STORAGE_BUCKET', 'complaint-evidence');

        if ($baseUrl === '' || $serviceKey === '') {
            throw new RuntimeException('Supabase Storage credentials are not configured.');
        }

        $endpoint = "{$baseUrl}/storage/v1/object/sign/{$bucket}/" . ltrim($storagePath, '/');
        $res = $this->http->request('POST', $endpoint, [
            'Authorization' => "Bearer {$serviceKey}",
            'apikey' => $serviceKey,
            'Content-Type' => 'application/json',
        ], json_encode(['expiresIn' => $expiresInSeconds], JSON_THROW_ON_ERROR));

        if ($res['status'] < 200 || $res['status'] >= 300) {
            throw new RuntimeException('Failed to sign Supabase download URL: ' . ($res['error'] ?: $res['body']));
        }

        $decoded = json_decode($res['body'], true);
        $signedPath = is_array($decoded) ? (string) ($decoded['signedURL'] ?? '') : '';
        if ($signedPath === '') {
            throw new RuntimeException('Supabase Storage returned an empty download URL.');
        }

        return str_starts_with($signedPath, 'http') ? $signedPath : "{$baseUrl}/storage/v1{$signedPath}";
    }
}
