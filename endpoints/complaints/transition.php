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
    $action = trim((string) ($body['action'] ?? ''));
    if ($id === '' || $action === '') {
        JsonResponse::error('Both complaint id and workflow action are required.', 400);
    }

    $repo = new ComplaintRepository($pdo);
    $updated = $repo->transition($id, $user, $action, $body);
    $propagated = $repo->consumeLastPropagated();

    $dispatcher = new NotificationDispatcher($pdo, new CurlHttpClient());
    $notifications = $dispatcher->dispatchWorkflowTransition($updated, $action, $user);
    foreach ($propagated as $linkedUpdated) {
        $notifications = array_merge(
            $notifications,
            $dispatcher->dispatchWorkflowTransition($linkedUpdated, $action, $user)
        );
    }

    return [
        'complaint' => $updated,
        'propagated_case_ids' => array_values(array_map(static fn (array $r): string => (string) $r['id'], $propagated)),
        'notifications' => $notifications,
    ];
});
