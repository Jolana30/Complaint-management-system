<?php

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'AmboCMS\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path = __DIR__ . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
    if (is_file($path)) {
        require_once $path;
    }
});

\AmboCMS\Config\Env::load(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');

if (!function_exists('mb_substr')) {
    function mb_substr(string $string, int $start, ?int $length = null): string
    {
        return $length === null ? substr($string, $start) : substr($string, $start, $length);
    }
}

if (!function_exists('mb_strlen')) {
    function mb_strlen(string $string): int
    {
        return strlen($string);
    }
}
