<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Discipline\StudentConduct;
use AmboCMS\Discipline\StudentWarnings;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;

Endpoint::run('GET', static function ($pdo, $user): array {
    $role = (string) ($user['role'] ?? '');
    if (!in_array($role, ['student', 'dc', 'president'], true)) {
        JsonResponse::error('Only students, the Disciplinary Committee, and the President may view student conduct cases.', 403);
    }

    $conduct = new StudentConduct($pdo);
    $id = isset($_GET['id']) ? trim((string) $_GET['id']) : '';

    if ($id !== '') {
        $item = $conduct->findForUser($id, $user);
        if ($item === null) {
            JsonResponse::error('Student conduct case not found.', 404);
        }
        return ['case' => $item];
    }

    $payload = ['cases' => $conduct->listForUser($user)];
    if ($role === 'student') {
        $studentUuid = (string) ($user['id'] ?? '');
        $payload['warnings'] = $conduct->warningsForStudent($studentUuid);
        $payload['active_warning_count'] = (new StudentWarnings($pdo))->activeCount($studentUuid);
        $payload['warning_threshold'] = StudentWarnings::THRESHOLD;
    }
    return $payload;
});
