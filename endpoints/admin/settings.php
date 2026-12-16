<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Admin\Settings;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;

// GET: anyone signed in can read the current semester. POST: system administrator sets it.
Endpoint::run(['GET', 'POST'], static function ($pdo, $user): array {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = JsonResponse::readJsonBody();
        Settings::setCurrentSemester($pdo, $user, (string) ($body['current_semester'] ?? ''));
    }
    return ['current_semester' => Settings::currentSemester($pdo)];
});
