<?php

declare(strict_types=1);

namespace AmboCMS\Admin;

use AmboCMS\Auth\AccountActivation;
use AmboCMS\Auth\AuthDirectory;
use AmboCMS\Auth\SupabaseAuthAdmin;
use AmboCMS\Security\AuthMiddleware;
use DomainException;
use PDO;

/**
 * Accounts and roles, run by the system administrator (University ICT). Decided 5 Dec 2026:
 *  - Only a sysadmin manages accounts. A sysadmin never reads complaints.
 *  - Granting dc, president or sysadmin needs a second sysadmin to approve.
 *    Taking a role away applies at once (removing access is the safe direction).
 *  - Nobody changes their own role or deactivates their own account.
 *  - The last active sysadmin can't be removed, so the university can't lock itself out.
 *  - Every action is written to the admin log.
 */
final class RoleManager
{
    /** Roles that judge or administer: granting one needs a second sysadmin. */
    // Roles that judge or administer: granting one needs a second system administrator.
    public const SENSITIVE_ROLES = ['dc', 'vpaa', 'president', 'sysadmin'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $actor
     * @return array<int, array<string, mixed>>
     */
    public function listAccounts(array $actor): array
    {
        self::requireSysadmin($actor);
        $stmt = $this->pdo->query(
            'SELECT id, full_name, institutional_id, role, department, email, telegram_chat_id,
                    is_active, activated_at, must_change_password, temp_password, created_at
             FROM profiles ORDER BY role, full_name'
        );
        $rows = $stmt ? ($stmt->fetchAll() ?: []) : [];
        foreach ($rows as &$row) {
            $mustChange = !in_array($row['must_change_password'] ?? true, [false, 0, '0', 'f', 'false', null, ''], true);
            if (!$mustChange) {
                $row['temp_password'] = null;
            }
        }
        unset($row);
        return $rows;
    }

    /**
     * Create an account with a non-sensitive role. A sensitive role is then requested
     * separately, so creating an account can never skip the second approval.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input full_name, institutional_id, role, department, optional email
     * @return array<string, mixed>
     */
    public function createAccount(array $actor, array $input, AuthDirectory $directory): array
    {
        self::requireSysadmin($actor);
        $name = trim((string) ($input['full_name'] ?? ''));
        $staffId = trim((string) ($input['institutional_id'] ?? ''));
        $email = trim((string) ($input['email'] ?? ''));
        $role = AuthMiddleware::normalizeRole((string) ($input['role'] ?? ''));
        $department = trim((string) ($input['department'] ?? ''));

        if ($name === '' || mb_strlen($name) > 120) {
            throw new DomainException('Enter the person\'s full name.', 422);
        }
        if ($staffId === '' || mb_strlen($staffId) > 40) {
            throw new DomainException('Enter the staff or student ID.', 422);
        }
        if (!in_array($role, AuthMiddleware::VALID_ROLES, true)) {
            throw new DomainException('Choose a valid role.', 422);
        }
        $staffId = self::validateInstitutionalId($staffId, $role);
        // Email is optional: students here rarely read their university mailbox, so the
        // person is started with an activation code sent to their Telegram or given in person.
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new DomainException('That email address does not look right. You can also leave it blank.', 422);
        }
        if ($department === '') {
            throw new DomainException('Enter the department.', 422);
        }
        $dup = $this->pdo->prepare('SELECT 1 FROM profiles WHERE lower(institutional_id) = lower(:sid) LIMIT 1');
        $dup->execute(['sid' => $staffId]);
        if ($dup->fetch()) {
            throw new DomainException('An account with this ID already exists.', 422);
        }

        // The login is created first and the profile takes its id, because everything in
        // the system identifies a person by that one id. A temporary password is generated
        // so it can be printed on the user's paper; must_change_password defaults to true.
        $authEmail = SupabaseAuthAdmin::authEmailFor($staffId);
        $tempPassword = AccountActivation::generateTemporaryPassword();
        $authUserId = $directory->createUser($authEmail, $tempPassword, ['full_name' => $name]);
        $id = self::newUuid();

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO profiles (id, full_name, institutional_id, role, department, email, auth_email, auth_user_id, temp_password, is_active)
                 VALUES (:id, :name, :sid, :role, :dept, :email, :auth_email, :auth_user_id, :temp_pwd, :active)'
            );
            $stmt->execute([
                'id' => $id,
                'auth_user_id' => $authUserId,
                'name' => $name,
                'sid' => $staffId,
                'role' => $role,
                'dept' => $department,
                'email' => $email !== '' ? $email : null,
                'auth_email' => $authEmail,
                'temp_pwd' => $tempPassword,
                'active' => 'true',
            ]);
            AdminLog::append($this->pdo, $actor, 'account_created', 'profile', $id, ['role' => $role, 'institutional_id' => $staffId, 'department' => $department]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        $profile = $this->profile($id);
        $profile['temporary_password'] = $tempPassword;
        return $profile;
    }

    /**
     * @param array<string, mixed> $actor
     * @return array{status: string, request_id?: string, profile: array<string, mixed>}
     */
    public function changeRole(array $actor, string $targetId, string $newRole, string $reason): array
    {
        self::requireSysadmin($actor);
        $newRole = AuthMiddleware::normalizeRole($newRole);
        $reason = trim($reason);
        $target = $this->profile($targetId);

        if ($targetId === (string) $actor['id']) {
            throw new DomainException('You cannot change your own role. Ask another system administrator.', 403);
        }
        if (!in_array($newRole, AuthMiddleware::VALID_ROLES, true)) {
            throw new DomainException('Choose a valid role.', 422);
        }
        $current = AuthMiddleware::normalizeRole((string) $target['role']);
        if ($current === $newRole) {
            throw new DomainException('This account already has that role.', 422);
        }
        if ($current === 'student') {
            throw new DomainException('A student account cannot be changed to a staff role.', 422);
        }
        if ($newRole === 'student') {
            throw new DomainException('A staff account cannot be changed to a student role.', 422);
        }
        if ($reason === '') {
            throw new DomainException('Give a reason for the change (e.g. the appointment letter).', 422);
        }
        if ($current === 'sysadmin') {
            $this->assertNotLastSysadmin($targetId);
        }

        $this->applyRole($actor, $targetId, $current, $newRole, $reason, null);
        return ['status' => 'applied', 'profile' => $this->profile($targetId)];
    }

    /**
     * @param array<string, mixed> $actor
     * @return array<int, array<string, mixed>>
     */
    public function pendingRequests(array $actor): array
    {
        self::requireSysadmin($actor);
        $stmt = $this->pdo->query(
            "SELECT r.*, p.full_name AS target_name, p.institutional_id AS target_staff_id, q.full_name AS requested_by_name
             FROM role_change_requests r
             JOIN profiles p ON p.id = r.target_uuid
             LEFT JOIN profiles q ON q.id = r.requested_by
             WHERE r.status = 'pending' ORDER BY r.requested_at"
        );
        return $stmt ? ($stmt->fetchAll() ?: []) : [];
    }

    /**
     * @param array<string, mixed> $actor
     * @return array<string, mixed> the decided request
     */
    public function decideRequest(array $actor, string $requestId, bool $approve, string $note = ''): array
    {
        self::requireSysadmin($actor);
        $stmt = $this->pdo->prepare('SELECT * FROM role_change_requests WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $requestId]);
        $req = $stmt->fetch();
        if (!is_array($req) || $req['status'] !== 'pending') {
            throw new DomainException('This request is no longer waiting for a decision.', 404);
        }
        if ((string) $req['requested_by'] === (string) $actor['id']) {
            throw new DomainException('A different system administrator must approve this. You made the request.', 403);
        }
        if ((string) $req['target_uuid'] === (string) $actor['id']) {
            throw new DomainException('You cannot decide a request about your own account.', 403);
        }

        $target = $this->profile((string) $req['target_uuid']);
        $stillCurrent = AuthMiddleware::normalizeRole((string) $target['role']) === (string) $req['from_role'];
        $outcome = ($approve && $stillCurrent) ? 'approved' : 'rejected';

        $this->pdo->beginTransaction();
        try {
            $upd = $this->pdo->prepare('UPDATE role_change_requests SET status = :s, decided_by = :by, decided_at = :at WHERE id = :id');
            $upd->execute(['s' => $outcome, 'by' => $actor['id'], 'at' => gmdate('Y-m-d\TH:i:s\Z'), 'id' => $requestId]);
            if ($outcome === 'approved') {
                $this->applyRole($actor, (string) $req['target_uuid'], (string) $req['from_role'], (string) $req['to_role'], (string) $req['reason'], $requestId, inTransaction: true);
            } else {
                AdminLog::append($this->pdo, $actor, 'role_change_rejected', 'profile', (string) $req['target_uuid'], [
                    'request_id' => $requestId, 'to' => $req['to_role'],
                    'note' => $approve && !$stillCurrent ? 'The account\'s role changed since the request was made.' : $note,
                ]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
        if ($approve && !$stillCurrent) {
            throw new DomainException('The account\'s role changed since this request was made, so it was rejected. Make a new request if it is still needed.', 409);
        }
        $req['status'] = $outcome;
        return $req;
    }

    /**
     * @param array<string, mixed> $actor
     * @return array<string, mixed>
     */
    public function setActive(array $actor, string $targetId, bool $active, string $reason): array
    {
        self::requireSysadmin($actor);
        $target = $this->profile($targetId);
        if ($targetId === (string) $actor['id']) {
            throw new DomainException('You cannot deactivate your own account.', 403);
        }
        if (trim($reason) === '') {
            throw new DomainException('Give a reason (e.g. left the university).', 422);
        }
        if (!$active && AuthMiddleware::normalizeRole((string) $target['role']) === 'sysadmin') {
            $this->assertNotLastSysadmin($targetId);
        }
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('UPDATE profiles SET is_active = :a WHERE id = :id');
            $stmt->execute(['a' => $active ? 'true' : 'false', 'id' => $targetId]);
            AdminLog::append($this->pdo, $actor, $active ? 'account_reactivated' : 'account_deactivated', 'profile', $targetId, ['reason' => trim($reason)]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        return $this->profile($targetId);
    }

    /**
     * @param array<string, mixed> $actor
     */
    private function applyRole(array $actor, string $targetId, string $from, string $to, string $reason, ?string $requestId, bool $inTransaction = false): void
    {
        $run = function () use ($actor, $targetId, $from, $to, $reason, $requestId): void {
            $stmt = $this->pdo->prepare('UPDATE profiles SET role = :r WHERE id = :id');
            $stmt->execute(['r' => $to, 'id' => $targetId]);
            AdminLog::append($this->pdo, $actor, 'role_changed', 'profile', $targetId, array_filter([
                'from' => $from, 'to' => $to, 'reason' => $reason, 'approved_request' => $requestId,
            ], static fn ($v) => $v !== null));
        };
        if ($inTransaction) {
            $run();
            return;
        }
        $this->pdo->beginTransaction();
        try {
            $run();
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Enforce Ambo University institutional ID format by role.
     * - Students: ugr/12345/16 or pgr/12345/16
     * - Staff:    FAC/4891/08, HOD/1022/02, DIR/5512/03, UDC/7710/05, VPAA/0002/03, EXEC/0001/01, ICT/0007/10
     */
    public static function validateInstitutionalId(string $rawId, string $role): string
    {
        $id = trim($rawId);
        if ($role === 'student') {
            if (preg_match('/^(ugr|pgr)\/(\d{4,6})\/(\d{2})$/i', $id, $m) !== 1) {
                throw new DomainException('Student ID must match e.g. ugr/12345/16 (or pgr/12345/16).', 422);
            }
            return strtolower($m[1]) . '/' . $m[2] . '/' . $m[3];
        }
        if (preg_match('/^(ugr|pgr)\//i', $id) === 1 || preg_match('/^([A-Za-z]{2,5})\/(\d{3,5})\/(\d{2})$/', $id, $m) !== 1) {
            throw new DomainException('Staff ID must match e.g. FAC/4891/08 (2–5 letters / 3–5 digits / 2-digit year).', 422);
        }
        return strtoupper($m[1]) . '/' . $m[2] . '/' . $m[3];
    }

    /** profiles.id is ours; the login's id is recorded separately (migration 011). */
    private static function newUuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    private function assertNotLastSysadmin(string $targetId): void
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS n FROM profiles WHERE role = 'sysadmin' AND id <> :id AND CAST(is_active AS TEXT) IN ('true', 't', '1')"
        );
        $stmt->execute(['id' => $targetId]);
        if ((int) ($stmt->fetch()['n'] ?? 0) < 1) {
            throw new DomainException('This is the last active system administrator. Appoint another one first.', 422);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(string $id): array
    {
        $stmt = $this->pdo->prepare('SELECT id, full_name, institutional_id, role, department, email, is_active FROM profiles WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new DomainException('Account not found.', 404);
        }
        return $row;
    }

    /**
     * @param array<string, mixed> $actor
     */
    public static function requireSysadmin(array $actor): void
    {
        if (AuthMiddleware::normalizeRole((string) ($actor['role'] ?? '')) !== 'sysadmin') {
            throw new DomainException('Only a system administrator can do this.', 403);
        }
    }

    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
