<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Admin\AdminLog;
use AmboCMS\Auth\AccountActivation;
use AmboCMS\Auth\SupabaseAuthAdmin;
use AmboCMS\Config\Env;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\JsonResponse;

/**
 * One-off setup, run by University ICT when the system is first installed.
 *
 * Profiles that predate real login have no login behind them. This gives each one a
 * Supabase Auth login with a long random password that nobody is ever told, so no account
 * becomes usable here: a person still has to redeem an activation code and choose their
 * own password before they can sign in.
 *
 * It also creates the first system administrator, because every other account is created
 * by one, and returns a single activation code for that account. After that first code the
 * normal route applies: /api/auth/issue_code, run by a signed-in administrator.
 *
 * Guarded by CRON_SECRET, which lives only in the deployment's environment. Running it
 * again is harmless: accounts that already have a login are left alone.
 */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    JsonResponse::error('Method not allowed.', 405);
}

$cronSecret = Env::get('CRON_SECRET');
if ($cronSecret === '' || !hash_equals("Bearer {$cronSecret}", (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''))) {
    JsonResponse::error('Not found.', 404);
}

try {
    $pdo = SupabaseDb::connection();
    $directory = new SupabaseAuthAdmin(new CurlHttpClient());
    $body = JsonResponse::readJsonBody();

    // 1. The first system administrator, if the university has none yet.
    //    If migration 015 pre-seeded a sysadmin profile without a Supabase Auth login yet,
    //    record it so Step 3 still issues a one-time activation code once Step 2 links it.
    $existing = $pdo->query("SELECT COUNT(*) AS n FROM profiles WHERE role = 'sysadmin'")->fetch();
    $createdSysadmin = null;
    $bootstrapSysadmin = null;
    if ((int) ($existing['n'] ?? 0) === 0) {
        $name = trim((string) ($body['sysadmin_name'] ?? ''));
        $staffId = trim((string) ($body['sysadmin_id'] ?? ''));
        if ($name === '' || $staffId === '') {
            JsonResponse::error('Send sysadmin_name and sysadmin_id to create the first system administrator.', 422);
        }

        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $profileId = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));

        $insert = $pdo->prepare(
            'INSERT INTO profiles (id, full_name, institutional_id, role, department, auth_email, auth_user_id, is_active)
             VALUES (:id, :name, :sid, :role, :dept, :auth_email, :auth_user_id, true)'
        );
        $insert->execute([
            'id' => $profileId,
            'name' => $name,
            'sid' => $staffId,
            'role' => 'sysadmin',
            'dept' => 'ICT Directorate',
            'auth_email' => SupabaseAuthAdmin::authEmailFor($staffId),
            'auth_user_id' => $directory->createUser(
                SupabaseAuthAdmin::authEmailFor($staffId),
                bin2hex(random_bytes(24)),
                ['full_name' => $name]
            ),
        ]);
        $createdSysadmin = ['id' => $profileId, 'institutional_id' => $staffId, 'full_name' => $name];
        $bootstrapSysadmin = $createdSysadmin;
    } else {
        $linkedSys = $pdo->query("SELECT COUNT(*) AS n FROM profiles WHERE role = 'sysadmin' AND auth_user_id IS NOT NULL")->fetch();
        if ((int) ($linkedSys['n'] ?? 0) === 0) {
            $seeded = $pdo->query("SELECT id, institutional_id, full_name FROM profiles WHERE role = 'sysadmin' AND auth_user_id IS NULL ORDER BY created_at, id LIMIT 1")->fetch();
            if (is_array($seeded)) {
                $bootstrapSysadmin = [
                    'id' => (string) $seeded['id'],
                    'institutional_id' => (string) $seeded['institutional_id'],
                    'full_name' => (string) $seeded['full_name'],
                ];
            }
        }
    }

    // 2. Give every account that predates real login a login of its own.
    $pending = $pdo->query(
        'SELECT id, full_name, institutional_id FROM profiles WHERE auth_user_id IS NULL ORDER BY institutional_id'
    )->fetchAll() ?: [];

    $linked = [];
    $failed = [];
    $update = $pdo->prepare('UPDATE profiles SET auth_email = :email, auth_user_id = :auth_id WHERE id = :id');
    foreach ($pending as $person) {
        $authEmail = SupabaseAuthAdmin::authEmailFor((string) $person['institutional_id']);
        try {
            // The password here is random and discarded; the person replaces it when they
            // redeem their code. Nobody can sign in with an account in this state.
            $authUserId = $directory->createUser($authEmail, bin2hex(random_bytes(24)), [
                'full_name' => (string) $person['full_name'],
            ]);
            $update->execute(['email' => $authEmail, 'auth_id' => $authUserId, 'id' => $person['id']]);
            $linked[] = (string) $person['institutional_id'];
        } catch (\Throwable $e) {
            error_log('[AmboCMS] bootstrap could not create a login for ' . $person['institutional_id'] . ': ' . $e->getMessage());
            $failed[] = (string) $person['institutional_id'];
        }
    }

    $systemActor = ['id' => null, 'role' => 'system'];
    AdminLog::append($pdo, $systemActor, 'bootstrap_logins_created', 'system', null, [
        'logins_created' => count($linked),
        'failed' => $failed,
        'first_sysadmin' => $bootstrapSysadmin['institutional_id'] ?? null,
    ]);

    // 3. Initial credentials for the first administrator, so there is a way in.
    //    Returns both an activation code (API) and a temporary password (usable directly in login.html).
    $firstCode = null;
    $firstTempPassword = null;
    if ($bootstrapSysadmin !== null && !in_array($bootstrapSysadmin['institutional_id'], $failed, true)) {
        $activation = new AccountActivation($pdo, $directory);
        $issued = $activation->issueFirstAdministratorCode($bootstrapSysadmin['id']);
        $firstCode = ['code' => $issued['code'], 'expires_at' => $issued['expires_at']];
        $issuedTemp = $activation->issueFirstAdministratorTemporaryPassword($bootstrapSysadmin['id']);
        $firstTempPassword = $issuedTemp['password'];
    }

    JsonResponse::send([
        'ok' => true,
        'logins_created' => count($linked),
        'accounts' => $linked,
        'failed' => $failed,
        'first_sysadmin' => $bootstrapSysadmin,
        // Shown once, to whoever holds the deployment secret. Every later credential goes
        // through a signed-in administrator.
        'first_activation_code' => $firstCode,
        'first_temporary_password' => $firstTempPassword,
    ]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
