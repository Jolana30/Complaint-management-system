<?php

declare(strict_types=1);

namespace AmboCMS\Config;

/**
 * Lightweight environment variable loader supporting .env files and serverless env vars.
 */
final class Env
{
    private static bool $loaded = false;

    public static function load(string $envFile): void
    {
        if (self::$loaded || !is_file($envFile)) {
            self::$loaded = true;
            return;
        }

        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            self::$loaded = true;
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $eqPos = strpos($trimmed, '=');
            if ($eqPos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $eqPos));
            $val = trim(substr($trimmed, $eqPos + 1));
            $val = trim($val, "\"'");
            if ($key !== '' && getenv($key) === false) {
                putenv("$key=$val");
                $_ENV[$key] = $val;
            }
        }

        self::$loaded = true;
    }

    public static function get(string $key, string $default = ''): string
    {
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return (string) $_ENV[$key];
        }
        $val = getenv($key);
        if ($val !== false && $val !== '') {
            return (string) $val;
        }
        return $default;
    }

    public static function isDemo(): bool
    {
        return strtolower(self::get('APP_ENV', 'production')) === 'demo';
    }
}
