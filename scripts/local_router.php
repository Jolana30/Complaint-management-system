<?php

declare(strict_types=1);

/**
 * Local development router for `php -S localhost:8000 scripts/local_router.php`.
 * Mirrors vercel.json routing while keeping internal files (.env, src/, endpoints/, etc.) private.
 */

$root = dirname(__DIR__);
$path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');

// Route /api/* through the single API entry point (mirrors vercel.json).
if (preg_match('#^/api(?:/(.*))?$#', $path, $m)) {
    $_GET['__route'] = $m[1] ?? '';
    $_SERVER['SCRIPT_NAME'] = '/api/index.php';
    require $root . '/api/index.php';
    return true;
}

if ($path === '/' || $path === '') {
    header('Content-Type: text/html; charset=UTF-8');
    readfile($root . '/index.html');
    return true;
}

// Block sensitive/internal paths from direct static access.
$normalized = ltrim($path, '/');
if (preg_match('#^(?:\.|src/|endpoints/|supabase/|tests/|scripts/|database/|config/|\.backup/)#i', $normalized)) {
    http_response_code(404);
    echo 'Not found.';
    return true;
}

$target = realpath($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized));
if ($target !== false && str_starts_with($target, $root . DIRECTORY_SEPARATOR) && is_file($target)) {
    return false; // Let PHP's built-in server serve the static file.
}

http_response_code(404);
echo 'Not found.';
return true;
