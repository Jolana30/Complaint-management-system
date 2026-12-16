<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Admin\Settings;
use AmboCMS\Http\Endpoint;
use AmboCMS\Roster\RosterRepository;

// GET ?course=CODE&department=...  -> teachers a student may name (id + name only)
// GET ?department=...&semester=... -> the full list, for the HoD (own department) or sysadmin
Endpoint::run('GET', static function ($pdo, $user): array {
    $repo = new RosterRepository($pdo);
    $department = trim((string) ($_GET['department'] ?? $user['department']));

    if (isset($_GET['course'])) {
        return ['teachers' => $repo->teachersForCourse($department, (string) $_GET['course'])];
    }

    $semester = trim((string) ($_GET['semester'] ?? Settings::currentSemester($pdo)));
    return [
        'department' => $department,
        'semester' => $semester,
        'entries' => $repo->listFor($user, $department, $semester),
    ];
});
