<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Discipline\StudentConduct;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Notifications\NotificationDispatcher;

Endpoint::run('POST', static function ($pdo, $user): array {
    $role = (string) ($user['role'] ?? '');
    if (!in_array($role, ['student', 'dc', 'president'], true)) {
        JsonResponse::error('Only students, the Disciplinary Committee, and the President may act on student conduct cases.', 403);
    }

    $body = JsonResponse::readJsonBody();
    $id = trim((string) ($body['id'] ?? ''));
    $action = trim((string) ($body['action'] ?? ''));
    if ($id === '' || $action === '') {
        JsonResponse::error('Both conduct case id and action are required.', 400);
    }

    $conduct = new StudentConduct($pdo);
    $dispatcher = new NotificationDispatcher($pdo, new CurlHttpClient());

    switch ($action) {
        case 'record_penalty':
            $updated = $conduct->recordPenalty(
                $user,
                $id,
                (string) ($body['penalty'] ?? ''),
                (string) ($body['legal_basis'] ?? '')
            );
            $notifications = $dispatcher->dispatchConductPenaltyRecorded($updated);
            break;

        case 'appeal':
            $updated = $conduct->appeal($user, $id, (string) ($body['grounds'] ?? ''));
            $notifications = $dispatcher->dispatchConductAppealFiled($updated);
            break;

        case 'decide_appeal':
            $updated = $conduct->decideAppeal(
                $user,
                $id,
                (string) ($body['outcome'] ?? ''),
                (string) ($body['reason'] ?? ''),
                (string) ($body['new_penalty'] ?? '')
            );
            $notifications = $dispatcher->dispatchConductAppealDecided($updated, (string) ($user['id'] ?? ''));
            break;

        default:
            JsonResponse::error('Unknown conduct case action.', 400);
    }

    return [
        'case' => $conduct->findForUser($id, $user) ?? $updated,
        'notifications' => $notifications,
    ];
});
