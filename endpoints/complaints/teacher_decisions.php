<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Workflow\ComplaintRepository;

Endpoint::run('GET', static function ($pdo, $user): array {
    if (!in_array((string) ($user['role'] ?? ''), ['teacher', 'hod'], true)) {
        JsonResponse::error('Only teaching faculty may view their disciplinary decision notices.', 403);
    }
    return ['decisions' => (new ComplaintRepository($pdo))->listDisciplinaryDecisionsForTeacher($user)];
});
