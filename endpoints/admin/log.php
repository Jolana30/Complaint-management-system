<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Admin\AdminLog;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;

// Administrative log: system administrators, and the President for oversight.
Endpoint::run('GET', static function ($pdo, $user): array {
    if (!in_array($user['role'], ['sysadmin', 'president'], true)) {
        JsonResponse::error('Not allowed.', 403);
    }
    return ['entries' => AdminLog::recent($pdo, (int) ($_GET['limit'] ?? 100))];
});
