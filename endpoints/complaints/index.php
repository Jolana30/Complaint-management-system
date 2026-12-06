<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AuthMiddleware;
use AmboCMS\Workflow\ComplaintRepository;

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    JsonResponse::error('Method not allowed.', 405);
}

try {
    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    if ($user === null) {
        JsonResponse::error('Authentication required.', 401);
    }

    $repo = new ComplaintRepository($pdo);
    $id = isset($_GET['id']) ? trim((string) $_GET['id']) : '';

    if ($id !== '') {
        $item = $repo->findForUser($id, $user);
        if ($item === null) {
            JsonResponse::error('Complaint dossier not found.', 404);
        }
        JsonResponse::send(['ok' => true, 'complaint' => $item]);
    }

    $list = $repo->listForUser($user);
    JsonResponse::send(['ok' => true, 'complaints' => $list]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
