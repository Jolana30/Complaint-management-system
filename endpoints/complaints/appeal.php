<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Notifications\NotificationDispatcher;
use AmboCMS\Security\AuthMiddleware;
use AmboCMS\Workflow\ComplaintRepository;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    JsonResponse::error('Method not allowed.', 405);
}

try {
    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    if ($user === null) {
        JsonResponse::error('Authentication required.', 401);
    }

    $body = JsonResponse::readJsonBody();
    $id = trim((string) ($body['id'] ?? ''));
    $grounds = trim((string) ($body['grounds'] ?? ''));
    if ($id === '' || $grounds === '') {
        JsonResponse::error('Complaint ID and grounds of appeal are required.', 400);
    }

    $repo = new ComplaintRepository($pdo);
    $existing = $repo->findForUser($id, $user);
    if ($existing === null) {
        JsonResponse::error('Complaint not found.', 404);
    }

    if (!empty($existing['appeal_deadline_at']) && strtotime((string) $existing['appeal_deadline_at']) < time()) {
        JsonResponse::error('The 7-day statutory appeal window has expired.', 422);
    }

    $updated = $repo->transition($id, $user, 'file_appeal', ['grounds' => $grounds]);
    $dispatcher = new NotificationDispatcher($pdo, new CurlHttpClient());
    $notifications = $dispatcher->dispatchWorkflowTransition($updated, 'file_appeal', $user);

    JsonResponse::send([
        'ok' => true,
        'complaint' => $updated,
        'notifications' => $notifications,
    ]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
