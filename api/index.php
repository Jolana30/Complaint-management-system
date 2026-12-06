<?php

declare(strict_types=1);

/**
 * Single entry point for every /api/... address.
 *
 * Vercel's Hobby plan allows 12 serverless functions per deployment, and each PHP
 * file under api/ becomes one. So the handlers live in endpoints/ (same folder
 * layout as before) and this one function runs the right one. The addresses the
 * pages and the cron job use do not change: /api/complaints/track.php still works.
 */

require_once dirname(__DIR__) . '/src/autoload.php';

use AmboCMS\Http\JsonResponse;

// vercel.json rewrites /api/<route> to /api/index.php?__route=<route>.
$route = (string) ($_GET['__route'] ?? '');
unset($_GET['__route']);
if ($route === '') {
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $route = preg_replace('#^/?api/?#', '', $path) ?? '';
}
$route = trim($route, '/');
if (str_ends_with($route, '.php')) {
    $route = substr($route, 0, -4);
}

// Only plain names like "complaints/track": no dots, so no way out of endpoints/.
if ($route === '' || !preg_match('#^[a-z_]+(?:/[a-z_]+)?$#', $route)) {
    JsonResponse::error('Not found.', 404);
}

$base = dirname(__DIR__) . '/endpoints/';
$file = is_file($base . $route . '.php') ? $base . $route . '.php' : $base . $route . '/index.php';
if (!is_file($file)) {
    JsonResponse::error('Not found.', 404);
}

require $file;
