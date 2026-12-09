<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AuthMiddleware;
use AmboCMS\Workflow\ComplaintRepository;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    JsonResponse::error('Method not allowed.', 405);
}

try {
    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    if ($user === null) {
        JsonResponse::error('Authentication required.', 401);
    }

    if (in_array((string) ($user['role'] ?? ''), ['student', 'teacher', 'sysadmin'], true)) {
        JsonResponse::error('Only authorized staff reviewers may view or manage linked cases.', 403);
    }

    $repo = new ComplaintRepository($pdo);

    if ($method === 'GET') {
        $id = trim((string) ($_GET['id'] ?? ''));
        if ($id === '') {
            JsonResponse::error('Complaint id is required.', 400);
        }
        $case = $repo->findForUser($id, $user);
        if ($case === null) {
            JsonResponse::error('Complaint not found.', 404);
        }
        JsonResponse::send([
            'ok' => true,
            'parent_case_id' => $case['parent_case_id'] ?? null,
            'parent_case_summary' => $case['parent_case_summary'] ?? null,
            'linked_cases' => $case['linked_cases'] ?? [],
            'related_cases' => $case['related_cases'] ?? [],
        ]);
    }

    $body = JsonResponse::readJsonBody();
    $action = trim((string) ($body['action'] ?? 'link'));
    $childId = trim((string) ($body['child_id'] ?? ''));
    if ($childId === '') {
        JsonResponse::error('child_id is required.', 400);
    }

    if ($action === 'unlink') {
        $updated = $repo->unlinkFromPrimaryCase($childId, $user);
    } elseif ($action === 'link') {
        $primaryId = trim((string) ($body['primary_id'] ?? ''));
        if ($primaryId === '') {
            JsonResponse::error('primary_id is required.', 400);
        }
        $updated = $repo->linkToPrimaryCase($childId, $primaryId, $user);
    } else {
        JsonResponse::error('Unknown link action. Use "link" or "unlink".', 400);
    }

    JsonResponse::send(['ok' => true, 'complaint' => $updated]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
