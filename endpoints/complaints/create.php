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
    if ($user['role'] !== 'student') {
        JsonResponse::error('Only enrolled students can submit complaints.', 403);
    }

    $body = JsonResponse::readJsonBody();
    $title = trim((string) ($body['title'] ?? ''));
    $message = trim((string) ($body['message'] ?? ''));
    if ($title === '' || mb_strlen($message) < 50) {
        JsonResponse::error('Complaint title and a description of at least 50 characters are required.', 422);
    }

    $repo = new ComplaintRepository($pdo);
    $created = $repo->create($user, $body);

    $dispatcher = new NotificationDispatcher($pdo, new CurlHttpClient());
    $notificationResults = $dispatcher->dispatchComplaintCreated($created);

    JsonResponse::send([
        'ok' => true,
        'complaint' => $created,
        'notifications' => $notificationResults,
    ], 201);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
