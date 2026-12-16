<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Workflow\ComplaintRepository;

Endpoint::run(['GET', 'POST'], static function ($pdo, $user): array {
    if (in_array((string) ($user['role'] ?? ''), ['student', 'teacher', 'sysadmin'], true)) {
        JsonResponse::error('Only authorized staff reviewers may view or manage linked cases.', 403);
    }

    $repo = new ComplaintRepository($pdo);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $id = trim((string) ($_GET['id'] ?? ''));
        if ($id === '') {
            JsonResponse::error('Complaint id is required.', 400);
        }
        $case = $repo->findForUser($id, $user);
        if ($case === null) {
            JsonResponse::error('Complaint not found.', 404);
        }
        return [
            'parent_case_id' => $case['parent_case_id'] ?? null,
            'parent_case_summary' => $case['parent_case_summary'] ?? null,
            'linked_cases' => $case['linked_cases'] ?? [],
            'related_cases' => $case['related_cases'] ?? [],
        ];
    }

    $body = JsonResponse::readJsonBody();
    $action = trim((string) ($body['action'] ?? 'link'));
    $childId = trim((string) ($body['child_id'] ?? ''));
    if ($childId === '') {
        JsonResponse::error('child_id is required.', 400);
    }

    if ($action === 'unlink') {
        return ['complaint' => $repo->unlinkFromPrimaryCase($childId, $user)];
    }
    if ($action === 'link') {
        $primaryId = trim((string) ($body['primary_id'] ?? ''));
        if ($primaryId === '') {
            JsonResponse::error('primary_id is required.', 400);
        }
        return ['complaint' => $repo->linkToPrimaryCase($childId, $primaryId, $user)];
    }
    JsonResponse::error('Unknown link action. Use "link" or "unlink".', 400);
});
