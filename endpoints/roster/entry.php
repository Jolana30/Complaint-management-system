<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Roster\RosterRepository;

// POST {action: "add", department, semester, course_code, course_name, section, teacher_staff_id}
// POST {action: "remove", id}
Endpoint::run('POST', static function ($pdo, $user): array {
    $body = JsonResponse::readJsonBody();
    $repo = new RosterRepository($pdo);
    $action = $body['action'] ?? '';
    if ($action === 'remove') {
        $repo->removeEntry($user, (string) ($body['id'] ?? ''));
        return [];
    }
    if ($action === 'add') {
        $entry = $repo->addEntry($user, trim((string) ($body['department'] ?? '')), trim((string) ($body['semester'] ?? '')), $body);
        JsonResponse::send(['ok' => true, 'entry' => $entry], 201);
    }
    JsonResponse::error('Unknown action.', 400);
});
