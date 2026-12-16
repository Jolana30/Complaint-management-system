<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Workflow\ComplaintRepository;

Endpoint::run('GET', static function ($pdo, $user): array {
    $repo = new ComplaintRepository($pdo);
    $id = isset($_GET['id']) ? trim((string) $_GET['id']) : '';

    if ($id !== '') {
        $item = $repo->findForUser($id, $user);
        if ($item === null) {
            JsonResponse::error('Complaint dossier not found.', 404);
        }
        return ['complaint' => $item];
    }

    return ['complaints' => $repo->listForUser($user)];
});
