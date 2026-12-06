<?php

declare(strict_types=1);

namespace AmboCMS\Security;

/**
 * The caller's address, used only to throttle sign-in attempts.
 *
 * Behind Vercel the socket address is always the platform's, so the real client is the
 * first entry of x-forwarded-for. That header is caller-supplied and easy to forge, which
 * is why throttling also counts attempts per institutional ID: forging the header spreads
 * an attacker across buckets but does not lift the limit on the account they are after.
 */
final class ClientAddress
{
    public static function current(): string
    {
        $forwarded = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($forwarded !== '') {
            $first = trim(explode(',', $forwarded)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
                return $first;
            }
        }
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return filter_var($remote, FILTER_VALIDATE_IP) !== false ? $remote : '';
    }
}
