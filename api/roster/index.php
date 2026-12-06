<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AuthMiddleware;

use AmboCMS\Admin\Settings;
use AmboCMS\Roster\RosterRepository;

// GET ?course=CODE&department=...  -> teachers a student may name (id + name only)
// GET ?department=...&semester=... -> the full list, for the HoD (own department) or sysadmin
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    JsonResponse::error('Method not allowed.', 405);
}
try {
    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    if ($user === null) {
        JsonResponse::error('Authentication required.', 401);
    }
    $repo = new RosterRepository($pdo);
    $department = trim((string) ($_GET['department'] ?? $user['department']));

    if (isset($_GET['course'])) {
        JsonResponse::send(['ok' => true, 'teachers' => $repo->teachersForCourse($department, (string) $_GET['course'])]);
    }
    $semester = trim((string) ($_GET['semester'] ?? Settings::currentSemester($pdo)));
    JsonResponse::send(['ok' => true, 'department' => $department, 'semester' => $semester,
        'entries' => $repo->listFor($user, $department, $semester)]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
