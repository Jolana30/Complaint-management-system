<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AuthMiddleware;

use AmboCMS\Roster\RosterImporter;

// POST {department, semester, csv, mode: "preview" | "commit"}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    JsonResponse::error('Method not allowed.', 405);
}
try {
    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    if ($user === null) {
        JsonResponse::error('Authentication required.', 401);
    }
    $body = JsonResponse::readJsonBody();
    $importer = new RosterImporter($pdo);
    $department = trim((string) ($body['department'] ?? ''));
    $semester = trim((string) ($body['semester'] ?? ''));
    $csv = (string) ($body['csv'] ?? '');

    if (($body['mode'] ?? 'preview') === 'commit') {
        JsonResponse::send(['ok' => true] + $importer->commit($user, $department, $semester, $csv));
    }
    JsonResponse::send(['ok' => true, 'preview' => $importer->preview($user, $department, $semester, $csv)]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
