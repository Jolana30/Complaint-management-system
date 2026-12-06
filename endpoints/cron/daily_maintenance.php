<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Config\Env;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Discipline\StudentWarnings;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Notifications\NotificationDispatcher;

// Vercel Cron passes `Authorization: Bearer <CRON_SECRET>` when configured
$cronSecret = Env::get('CRON_SECRET');
if ($cronSecret !== '') {
    $auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if (!hash_equals("Bearer {$cronSecret}", $auth)) {
        JsonResponse::error('Unauthorized cron invocation.', 401);
    }
}

try {
    $pdo = SupabaseDb::connection();
    // 1. Keep-alive query to prevent Supabase Free Tier 7-day inactivity pause
    $pdo->query('SELECT 1');

    // 2. Scan overdue active complaints and dispatch SLA alerts
    $stmt = $pdo->query(
        "SELECT * FROM complaints
         WHERE status NOT IN ('resolved', 'declined', 'withdrawn')
           AND sla_due_at IS NOT NULL
           AND sla_due_at < now()
         LIMIT 20"
    );
    $overdue = $stmt ? $stmt->fetchAll() : [];

    $dispatcher = new NotificationDispatcher($pdo, new CurlHttpClient());
    $alerted = 0;
    foreach ($overdue as $complaint) {
        // Whoever has to act next: the teacher (and their HoD), the HoD or VPAA,
        // the Disciplinary Committee, or the Office of the President.
        $alerted += count($dispatcher->dispatchOverdue($complaint));
    }

    // 3. Confirm false-complaint warnings whose 7-day appeal window passed unused.
    //    Two active warnings open a student conduct case: tell the Disciplinary Committee.
    $reached = (new StudentWarnings($pdo))->confirmExpiredAppealWindows();
    foreach ($reached as $studentUuid) {
        $dispatcher->dispatchConductCaseOpened($studentUuid);
    }

    JsonResponse::send([
        'ok' => true,
        'warnings_reaching_threshold' => count($reached),
        'supabase_keepalive' => true,
        'overdue_scanned' => count($overdue),
        'alerts_dispatched' => $alerted,
        'timestamp' => gmdate('c'),
    ]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
