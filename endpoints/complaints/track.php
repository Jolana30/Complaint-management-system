<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AccessPolicy;
use AmboCMS\Security\AuditLogger;
use AmboCMS\Security\AuthMiddleware;
use AmboCMS\Workflow\ComplaintRepository;
use AmboCMS\Workflow\ComplaintStateMachine;

// The random reference is the only key (decided 6 Dec 2026: no separate PIN).
Endpoint::run('GET', static function (): array {
    $id = ComplaintStateMachine::normalizeReference((string) ($_GET['id'] ?? ''));
    if ($id === '') {
        JsonResponse::error('Enter your reference number.', 400);
    }

    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    $complaint = (new ComplaintRepository($pdo))->findById($id);

    $notRecognised = 'That reference does not match a complaint. Check it and try again.';
    $isAuthorized = $user !== null && $complaint !== null && AccessPolicy::canView($user, $complaint);
    if ($complaint === null || (!$isAuthorized && !ComplaintStateMachine::isRandomReference((string) $complaint['id']))) {
        JsonResponse::error($notRecognised, 404);
    }

    $timeline = is_array($complaint['timeline'] ?? null) ? $complaint['timeline'] : [];
    $tracking = ComplaintStateMachine::buildPublicTrackingView($complaint, $timeline);
    $tracking['audit_chain_valid'] = AuditLogger::verifyChain($timeline);

    return ['tracking' => $tracking];
}, auth: false, db: false);
