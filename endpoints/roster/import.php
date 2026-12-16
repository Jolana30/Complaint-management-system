<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Roster\RosterImporter;

// POST {department, semester, csv, mode: "preview" | "commit"}
Endpoint::run('POST', static function ($pdo, $user): array {
    $body = JsonResponse::readJsonBody();
    $importer = new RosterImporter($pdo);
    $department = trim((string) ($body['department'] ?? ''));
    $semester = trim((string) ($body['semester'] ?? ''));
    $csv = (string) ($body['csv'] ?? '');

    return ($body['mode'] ?? 'preview') === 'commit'
        ? $importer->commit($user, $department, $semester, $csv)
        : ['preview' => $importer->preview($user, $department, $semester, $csv)];
});
