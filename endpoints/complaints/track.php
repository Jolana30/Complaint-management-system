<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AccessPolicy;
use AmboCMS\Security\AuditLogger;
use AmboCMS\Security\AuthMiddleware;
use AmboCMS\Workflow\ComplaintRepository;
use AmboCMS\Workflow\ComplaintStateMachine;

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    JsonResponse::error('Method not allowed.', 405);
}

// The random reference is the only key (decided 6 Dec 2026: no separate PIN).
$id = ComplaintStateMachine::normalizeReference((string) ($_GET['id'] ?? ''));

if ($id === '') {
    JsonResponse::error('Enter your reference number.', 400);
}

try {
    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    $repo = new ComplaintRepository($pdo);
    $complaint = $repo->findById($id);

    // One answer for every miss, so nobody learns which references exist.
    $notRecognised = 'That reference does not match a complaint. Check it and try again.';
    if ($complaint === null) {
        JsonResponse::error($notRecognised, 404);
    }

    // Without signing in, only a random reference opens a case. Old references in
    // order (CMP-101, CMP-102...) can be counted through, so they need a login.
    $isAuthorizedUser = $user !== null && AccessPolicy::canView($user, $complaint);
    if (!$isAuthorizedUser && !ComplaintStateMachine::isRandomReference((string) $complaint['id'])) {
        JsonResponse::error($notRecognised, 404);
    }

    $timeline = is_array($complaint['timeline'] ?? null) ? $complaint['timeline'] : [];
    $tracking = ComplaintStateMachine::buildPublicTrackingView($complaint, $timeline);
    $tracking['audit_chain_valid'] = AuditLogger::verifyChain($timeline);

    JsonResponse::send(['ok' => true, 'tracking' => $tracking]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
