<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Admin\AdminLog;
use AmboCMS\Admin\RoleManager;
use AmboCMS\Auth\AccountActivation;
use AmboCMS\Auth\SupabaseAuthAdmin;
use AmboCMS\Config\Env;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;

/**
 * One-off setup, run by University ICT when the system is first installed.
 * Guarded by CRON_SECRET; re-running leaves existing logins alone.
 */
Endpoint::run('POST', static function (): array {
    $cronSecret = Env::get('CRON_SECRET');
    if ($cronSecret === '' || !hash_equals("Bearer {$cronSecret}", (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''))) {
        JsonResponse::error('Not found.', 404);
    }

    $pdo = SupabaseDb::connection();
    $directory = new SupabaseAuthAdmin(new CurlHttpClient());
    $body = JsonResponse::readJsonBody();

    // 1. First system administrator, if the university has none yet.
    $existing = SupabaseDb::findOne($pdo, "SELECT COUNT(*) AS n FROM profiles WHERE role = 'sysadmin'");
    $bootstrapSysadmin = null;
    if ((int) ($existing['n'] ?? 0) === 0) {
        $name = trim((string) ($body['sysadmin_name'] ?? ''));
        $staffId = trim((string) ($body['sysadmin_id'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120 || $staffId === '' || mb_strlen($staffId) > 40) {
            JsonResponse::error('Send valid sysadmin_name (<= 120 chars) and sysadmin_id (<= 40 chars) to create the first system administrator.', 422);
        }
        $staffId = RoleManager::validateInstitutionalId($staffId, 'sysadmin');

        $profileId = SupabaseDb::uuid();
        $authEmail = SupabaseAuthAdmin::authEmailFor($staffId);

        SupabaseDb::insert($pdo, 'profiles', [
            'id' => $profileId,
            'full_name' => $name,
            'institutional_id' => $staffId,
            'role' => 'sysadmin',
            'department' => 'ICT Directorate',
            'auth_email' => $authEmail,
            'auth_user_id' => $directory->createUser($authEmail, bin2hex(random_bytes(24)), ['full_name' => $name]),
        ], '', ['is_active' => 'true']);
        $bootstrapSysadmin = ['id' => $profileId, 'institutional_id' => $staffId, 'full_name' => $name];
    } else {
        $linkedSys = SupabaseDb::findOne($pdo, "SELECT COUNT(*) AS n FROM profiles WHERE role = 'sysadmin' AND auth_user_id IS NOT NULL");
        if ((int) ($linkedSys['n'] ?? 0) === 0) {
            $seeded = SupabaseDb::findOne($pdo, "SELECT id, institutional_id, full_name FROM profiles WHERE role = 'sysadmin' AND auth_user_id IS NULL ORDER BY created_at, id LIMIT 1");
            if ($seeded !== null) {
                $bootstrapSysadmin = [
                    'id' => (string) $seeded['id'],
                    'institutional_id' => (string) $seeded['institutional_id'],
                    'full_name' => (string) $seeded['full_name'],
                ];
            }
        }
    }

    // 2. Give every account that predates real login a login of its own.
    $pending = SupabaseDb::fetchAll($pdo, 'SELECT id, full_name, institutional_id FROM profiles WHERE auth_user_id IS NULL ORDER BY institutional_id');
    $linked = [];
    $failed = [];
    foreach ($pending as $person) {
        $authEmail = SupabaseAuthAdmin::authEmailFor((string) $person['institutional_id']);
        try {
            $authUserId = $directory->createUser($authEmail, bin2hex(random_bytes(24)), ['full_name' => (string) $person['full_name']]);
            SupabaseDb::update($pdo, 'profiles', ['auth_email' => $authEmail, 'auth_user_id' => $authUserId], ['id' => $person['id']]);
            $linked[] = (string) $person['institutional_id'];
        } catch (\Throwable $e) {
            error_log('[AmboCMS] bootstrap could not create a login for ' . $person['institutional_id'] . ': ' . $e->getMessage());
            $failed[] = (string) $person['institutional_id'];
        }
    }

    AdminLog::append($pdo, ['id' => null, 'role' => 'system'], 'bootstrap_logins_created', 'system', null, [
        'logins_created' => count($linked),
        'failed' => $failed,
        'first_sysadmin' => $bootstrapSysadmin['institutional_id'] ?? null,
    ]);

    // 3. Initial credentials for the first administrator.
    $firstCode = null;
    $firstTempPassword = null;
    if ($bootstrapSysadmin !== null && !in_array($bootstrapSysadmin['institutional_id'], $failed, true)) {
        $activation = new AccountActivation($pdo, $directory);
        $issued = $activation->issueFirstAdministratorCode($bootstrapSysadmin['id']);
        $firstCode = ['code' => $issued['code'], 'expires_at' => $issued['expires_at']];
        $firstTempPassword = $activation->issueFirstAdministratorTemporaryPassword($bootstrapSysadmin['id'])['password'];
    }

    return [
        'logins_created' => count($linked),
        'accounts' => $linked,
        'failed' => $failed,
        'first_sysadmin' => $bootstrapSysadmin,
        'first_activation_code' => $firstCode,
        'first_temporary_password' => $firstTempPassword,
    ];
}, auth: false, db: false);
