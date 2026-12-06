<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use AmboCMS\Config\Env;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\JsonResponse;

$dbReady = false;
$dbError = null;
if (SupabaseDb::isConfigured()) {
    try {
        SupabaseDb::connection()->query('SELECT 1');
        $dbReady = true;
    } catch (\Throwable $e) {
        error_log('[AmboCMS] health DB check failed: ' . $e->getMessage());
        $dbError = 'unavailable';
    }
}

JsonResponse::send([
    'ok' => true,
    'service' => 'Ambo University CMS PHP API',
    'app_env' => Env::get('APP_ENV', 'demo'),
    'supabase_db_connected' => $dbReady,
    'supabase_db_error' => $dbError,
    'timestamp' => gmdate('c'),
]);
