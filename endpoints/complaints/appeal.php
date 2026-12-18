<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Notifications\NotificationDispatcher;
use AmboCMS\Workflow\ComplaintRepository;

Endpoint::run('POST', static function ($pdo, $user): array {
    $body = JsonResponse::readJsonBody();
    $id = trim((string) ($body['id'] ?? ''));
    $grounds = trim((string) ($body['grounds'] ?? ''));
    if ($id === '' || $grounds === '' || mb_strlen($grounds) > 2000) {
        JsonResponse::error('Complaint ID and grounds of appeal (up to 2,000 characters) are required.', 422);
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
    $notifications = (new NotificationDispatcher($pdo, new CurlHttpClient()))
        ->dispatchWorkflowTransition($updated, 'file_appeal', $user);

    return ['complaint' => $updated, 'notifications' => $notifications];
});
