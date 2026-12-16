<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Notifications\NotificationDispatcher;
use AmboCMS\Workflow\ComplaintRepository;

Endpoint::run('POST', static function ($pdo, $user): never {
    if ($user['role'] !== 'student') {
        JsonResponse::error('Only enrolled students can submit complaints.', 403);
    }

    $body = JsonResponse::readJsonBody();
    $title = trim((string) ($body['title'] ?? ''));
    $message = trim((string) ($body['message'] ?? ''));
    if ($title === '' || mb_strlen($message) < 50) {
        JsonResponse::error('Complaint title and a description of at least 50 characters are required.', 422);
    }

    $created = (new ComplaintRepository($pdo))->create($user, $body);
    $notifications = (new NotificationDispatcher($pdo, new CurlHttpClient()))->dispatchComplaintCreated($created);

    JsonResponse::send(['ok' => true, 'complaint' => $created, 'notifications' => $notifications], 201);
});
