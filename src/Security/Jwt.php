<?php

declare(strict_types=1);

namespace AmboCMS\Security;

use AmboCMS\Config\Env;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\HttpClientInterface;

/**
 * Verifies a Supabase access token.
 *
 * Supabase signs user tokens one of two ways, and which one depends on when the project
 * was created and whether the legacy secret is still enabled:
 *   * HS256 with the shared JWT secret (SUPABASE_JWT_SECRET). Being phased out.
 *   * ES256 or RS256 with a key pair, where the public half is published at
 *     {SUPABASE_URL}/auth/v1/.well-known/jwks.json.
 * Both are handled here so the project can switch without a code change.
 *
 * Only the signature decides whether a token is trusted. A token signed by any other
 * project uses a different key, so it fails here before any claim is read.
 */
final class Jwt
{
    /** How long a fetched JWKS is reused before fetching again. */
    private const JWKS_TTL_SECONDS = 600;

    /** @var array<string, array{fetched_at: int, keys: array<int, array<string, mixed>>}> */
    private static array $jwksCache = [];

    /**
     * @return array<string, mixed>|null the claims, or null if the token is not trustworthy
     */
    public static function verify(string $jwt, ?HttpClientInterface $http = null): ?array
    {
        $segments = explode('.', $jwt);
        if (count($segments) !== 3) {
            return null;
        }
        [$headerB64, $payloadB64, $signatureB64] = $segments;

        $header = json_decode(self::base64UrlDecode($headerB64), true);
        $claims = json_decode(self::base64UrlDecode($payloadB64), true);
        if (!is_array($header) || !is_array($claims)) {
            return null;
        }

        $alg = (string) ($header['alg'] ?? '');
        $signature = self::base64UrlDecode($signatureB64);
        $signedInput = $headerB64 . '.' . $payloadB64;
        if ($signature === '') {
            return null;
        }

        $signatureIsGood = match ($alg) {
            'HS256' => self::verifyHs256($signedInput, $signature),
            'ES256', 'RS256' => self::verifyAsymmetric($alg, (string) ($header['kid'] ?? ''), $signedInput, $signature, $http),
            // "none", HS384 downgrades and anything else are refused outright.
            default => false,
        };
        if (!$signatureIsGood) {
            return null;
        }

        return self::claimsAreValid($claims) ? $claims : null;
    }

    /**
     * An expired token is worthless, so exp must be there and must be in the future.
     * iss and aud are checked when present: the signature already rules out other
     * projects, these only narrow it further.
     *
     * @param array<string, mixed> $claims
     */
    private static function claimsAreValid(array $claims): bool
    {
        $now = time();
        // A little slack, because the phone's clock and the server's rarely agree exactly.
        $skew = 60;

        if (!isset($claims['exp']) || !is_numeric($claims['exp']) || $now >= ((int) $claims['exp']) + $skew) {
            return false;
        }
        if (isset($claims['nbf']) && is_numeric($claims['nbf']) && $now + $skew < (int) $claims['nbf']) {
            return false;
        }

        $issuer = rtrim(Env::get('SUPABASE_URL'), '/');
        if ($issuer !== '' && isset($claims['iss']) && is_string($claims['iss'])) {
            if (rtrim($claims['iss'], '/') !== $issuer . '/auth/v1') {
                return false;
            }
        }

        if (isset($claims['aud'])) {
            $audiences = is_array($claims['aud']) ? $claims['aud'] : [$claims['aud']];
            if (!in_array('authenticated', array_map('strval', $audiences), true)) {
                return false;
            }
        }

        return true;
    }

    private static function verifyHs256(string $signedInput, string $signature): bool
    {
        $secret = Env::get('SUPABASE_JWT_SECRET');
        if ($secret === '') {
            return false;
        }
        return hash_equals(hash_hmac('sha256', $signedInput, $secret, true), $signature);
    }

    private static function verifyAsymmetric(
        string $alg,
        string $kid,
        string $signedInput,
        string $signature,
        ?HttpClientInterface $http
    ): bool {
        if (!function_exists('openssl_verify')) {
            return false;
        }

        $key = self::findKey($kid, $http, false);
        if ($key === null) {
            // A key the project has just rotated in will not be in the cached copy.
            $key = self::findKey($kid, $http, true);
        }
        if ($key === null) {
            return false;
        }

        $pem = self::jwkToPem($key);
        if ($pem === null) {
            return false;
        }

        // ECDSA signatures travel in a JWT as r and s laid end to end; OpenSSL wants DER.
        $derSignature = $alg === 'ES256' ? self::ecdsaRawToDer($signature) : $signature;
        if ($derSignature === null) {
            return false;
        }

        return openssl_verify($signedInput, $derSignature, $pem, OPENSSL_ALGO_SHA256) === 1;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function findKey(string $kid, ?HttpClientInterface $http, bool $forceRefresh): ?array
    {
        foreach (self::jwks($http, $forceRefresh) as $key) {
            if (!is_array($key)) {
                continue;
            }
            // With one published key and no kid in the header, that key is the only candidate.
            if ($kid === '' || (string) ($key['kid'] ?? '') === $kid) {
                return $key;
            }
        }
        return null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function jwks(?HttpClientInterface $http, bool $forceRefresh): array
    {
        $baseUrl = rtrim(Env::get('SUPABASE_URL'), '/');
        if ($baseUrl === '') {
            return [];
        }
        $url = $baseUrl . '/auth/v1/.well-known/jwks.json';
        $now = time();

        $cached = self::$jwksCache[$url] ?? null;
        if (!$forceRefresh && $cached !== null && $now - $cached['fetched_at'] < self::JWKS_TTL_SECONDS) {
            return $cached['keys'];
        }

        // Each serverless invocation starts with an empty in-process cache, so the fetched
        // copy is also kept in the one writable directory a Vercel function has.
        $cacheFile = sys_get_temp_dir() . '/ambo-cms-jwks-' . sha1($url) . '.json';
        if (!$forceRefresh && is_file($cacheFile) && $now - (int) @filemtime($cacheFile) < self::JWKS_TTL_SECONDS) {
            $onDisk = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($onDisk) && $onDisk !== []) {
                self::$jwksCache[$url] = ['fetched_at' => $now, 'keys' => $onDisk];
                return $onDisk;
            }
        }

        $client = $http ?? new CurlHttpClient();
        $res = $client->request('GET', $url, ['Accept' => 'application/json'], null, 4);
        if ($res['status'] < 200 || $res['status'] >= 300) {
            // Serve a stale copy rather than locking everyone out over a blip.
            return $cached['keys'] ?? [];
        }

        $decoded = json_decode((string) $res['body'], true);
        $keys = is_array($decoded) && is_array($decoded['keys'] ?? null) ? $decoded['keys'] : [];
        self::$jwksCache[$url] = ['fetched_at' => $now, 'keys' => $keys];
        if ($keys !== []) {
            @file_put_contents($cacheFile, json_encode($keys), LOCK_EX);
        }
        return $keys;
    }

    /**
     * Turn a published JWK into a PEM public key. Supabase uses EC P-256 or RSA.
     *
     * @param array<string, mixed> $jwk
     */
    private static function jwkToPem(array $jwk): ?string
    {
        $kty = (string) ($jwk['kty'] ?? '');

        if ($kty === 'EC') {
            if ((string) ($jwk['crv'] ?? '') !== 'P-256') {
                return null;
            }
            $x = self::base64UrlDecode((string) ($jwk['x'] ?? ''));
            $y = self::base64UrlDecode((string) ($jwk['y'] ?? ''));
            if (strlen($x) > 32 || strlen($y) > 32 || $x === '' || $y === '') {
                return null;
            }
            $algorithm = self::derTlv(0x30, self::derOid('2a8648ce3d0201') . self::derOid('2a8648ce3d030107'));
            $point = "\x04" . str_pad($x, 32, "\x00", STR_PAD_LEFT) . str_pad($y, 32, "\x00", STR_PAD_LEFT);
            return self::pem(self::derTlv(0x30, $algorithm . self::derTlv(0x03, "\x00" . $point)));
        }

        if ($kty === 'RSA') {
            $n = self::base64UrlDecode((string) ($jwk['n'] ?? ''));
            $e = self::base64UrlDecode((string) ($jwk['e'] ?? ''));
            if ($n === '' || $e === '') {
                return null;
            }
            $algorithm = self::derTlv(0x30, self::derOid('2a864886f70d010101') . self::derTlv(0x05, ''));
            $publicKey = self::derTlv(0x30, self::derUnsignedInt($n) . self::derUnsignedInt($e));
            return self::pem(self::derTlv(0x30, $algorithm . self::derTlv(0x03, "\x00" . $publicKey)));
        }

        return null;
    }

    private static function ecdsaRawToDer(string $signature): ?string
    {
        if (strlen($signature) !== 64) {
            return null;
        }
        return self::derTlv(
            0x30,
            self::derUnsignedInt(substr($signature, 0, 32)) . self::derUnsignedInt(substr($signature, 32, 32))
        );
    }

    private static function pem(string $der): string
    {
        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    private static function derOid(string $hex): string
    {
        return self::derTlv(0x06, (string) hex2bin($hex));
    }

    private static function derTlv(int $tag, string $value): string
    {
        return chr($tag) . self::derLength(strlen($value)) . $value;
    }

    private static function derLength(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }
        $bytes = '';
        while ($length > 0) {
            $bytes = chr($length & 0xFF) . $bytes;
            $length >>= 8;
        }
        return chr(0x80 | strlen($bytes)) . $bytes;
    }

    /** DER integers are signed, so a value whose top bit is set needs a leading zero byte. */
    private static function derUnsignedInt(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '') {
            $bytes = "\x00";
        }
        if ((ord($bytes[0]) & 0x80) !== 0) {
            $bytes = "\x00" . $bytes;
        }
        return self::derTlv(0x02, $bytes);
    }

    public static function base64UrlDecode(string $input): string
    {
        $padded = str_pad(strtr($input, '-_', '+/'), strlen($input) + (4 - strlen($input) % 4) % 4, '=');
        $decoded = base64_decode($padded, true);
        return $decoded === false ? '' : $decoded;
    }

    /** Test seam: drops the JWKS cache, both in this process and on disk. */
    public static function resetCache(): void
    {
        self::$jwksCache = [];
        foreach (glob(sys_get_temp_dir() . '/ambo-cms-jwks-*.json') ?: [] as $stale) {
            @unlink($stale);
        }
    }
}
