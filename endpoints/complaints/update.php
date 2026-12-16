<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Workflow\ComplaintRepository;

Endpoint::run(['POST', 'PATCH', 'PUT'], static function ($pdo, $user): array {
    $body = JsonResponse::readJsonBody();
    $id = trim((string) ($body['id'] ?? $_GET['id'] ?? ''));
    if ($id === '') {
        JsonResponse::error('Complaint ID is required.', 400);
    }

    return ['complaint' => (new ComplaintRepository($pdo))->updatePending($id, $user, $body)];
});
