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

$id = strtoupper(trim((string) ($_GET['id'] ?? '')));
$pin = strtoupper(trim((string) ($_GET['pin'] ?? '')));

if ($id === '') {
    JsonResponse::error('Enter your reference number.', 400);
}

try {
    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    $repo = new ComplaintRepository($pdo);
    $complaint = $repo->findById($id);

    // Same answer for "no such reference" and "wrong PIN", so nobody can
    // find out which reference numbers exist by guessing.
    $notRecognised = 'That reference number and PIN do not match a complaint. Check both and try again.';
    if ($complaint === null) {
        JsonResponse::error($notRecognised, 404);
    }

    $isAuthorizedUser = $user !== null && AccessPolicy::canView($user, $complaint);

    if (!$isAuthorizedUser) {
        $expectedPin = strtoupper((string) ($complaint['tracking_pin'] ?? ''));
        if ($pin === '' || !hash_equals($expectedPin, $pin)) {
            JsonResponse::error($notRecognised, 404);
        }
    }

    $timeline = is_array($complaint['timeline'] ?? null) ? $complaint['timeline'] : [];
    $tracking = ComplaintStateMachine::buildPublicTrackingView($complaint, $timeline);
    $tracking['audit_chain_valid'] = AuditLogger::verifyChain($timeline);

    JsonResponse::send(['ok' => true, 'tracking' => $tracking]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
