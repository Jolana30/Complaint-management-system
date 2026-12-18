<?php

declare(strict_types=1);

namespace AmboCMS\Admin;

use AmboCMS\Auth\AccountActivation;
use AmboCMS\Auth\AuthDirectory;
use AmboCMS\Auth\SupabaseAuthAdmin;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Security\AuthMiddleware;
use DomainException;
use PDO;

/**
 * Accounts and roles, run by the system administrator (University ICT).
 */
final class RoleManager
{
    public const SENSITIVE_ROLES = ['dc', 'vpaa', 'president', 'sysadmin'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<int, array<string, mixed>> */
    public function listAccounts(array $actor): array
    {
        self::requireSysadmin($actor);
        $rows = SupabaseDb::fetchAll(
            $this->pdo,
            'SELECT id, full_name, institutional_id, role, department, email, telegram_chat_id,
                    is_active, activated_at, must_change_password, temp_password, created_at
             FROM profiles ORDER BY role, full_name'
        );
        foreach ($rows as &$row) {
            if (in_array($row['must_change_password'] ?? true, [false, 0, '0', 'f', 'false', null, ''], true)) {
                $row['temp_password'] = null;
            }
        }
        unset($row);
        return $rows;
    }

    /** @return array<string, mixed> */
    public function createAccount(array $actor, array $input, AuthDirectory $directory): array
    {
        self::requireSysadmin($actor);
        $name = trim((string) ($input['full_name'] ?? ''));
        $staffId = trim((string) ($input['institutional_id'] ?? ''));
        $email = self::normalizeOptionalEmail((string) ($input['email'] ?? ''));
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
        if ($department === '' || mb_strlen($department) > 120) {
            throw new DomainException('Enter the department (up to 120 characters).', 422);
        }
        if (SupabaseDb::findOne($this->pdo, 'SELECT 1 FROM profiles WHERE lower(institutional_id) = lower(:sid) LIMIT 1', ['sid' => $staffId]) !== null) {
            throw new DomainException('An account with this ID already exists.', 422);
        }

        $authEmail = SupabaseAuthAdmin::authEmailFor($staffId);
        $tempPassword = AccountActivation::generateTemporaryPassword();
        $authUserId = $directory->createUser($authEmail, $tempPassword, ['full_name' => $name]);
        $id = self::uuid();

        SupabaseDb::transaction($this->pdo, function () use ($id, $authUserId, $name, $staffId, $role, $department, $email, $authEmail, $tempPassword, $actor): void {
            SupabaseDb::insert($this->pdo, 'profiles', [
                'id' => $id,
                'full_name' => $name,
                'institutional_id' => $staffId,
                'role' => $role,
                'department' => $department,
                'email' => $email,
                'auth_email' => $authEmail,
                'auth_user_id' => $authUserId,
                'temp_password' => $tempPassword,
                'is_active' => 'true',
            ]);
            AdminLog::append($this->pdo, $actor, 'account_created', 'profile', $id, [
                'role' => $role,
                'institutional_id' => $staffId,
                'department' => $department,
            ]);
        });

        $profile = $this->profile($id);
        $profile['temporary_password'] = $tempPassword;
        return $profile;
    }

    /** @return array{status: string, request_id?: string, profile: array<string, mixed>} */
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
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new DomainException('Give a reason for the change (up to 500 characters, e.g. the appointment letter).', 422);
        }
        if ($current === 'sysadmin') {
            $this->assertNotLastSysadmin($targetId);
        }

        SupabaseDb::transaction($this->pdo, function () use ($actor, $targetId, $current, $newRole, $reason): void {
            $this->applyRoleInTx($actor, $targetId, $current, $newRole, $reason, null);
        });
        return ['status' => 'applied', 'profile' => $this->profile($targetId)];
    }

    /** @return array<int, array<string, mixed>> */
    public function pendingRequests(array $actor): array
    {
        self::requireSysadmin($actor);
        return SupabaseDb::fetchAll(
            $this->pdo,
            "SELECT r.*, p.full_name AS target_name, p.institutional_id AS target_staff_id, q.full_name AS requested_by_name
             FROM role_change_requests r
             JOIN profiles p ON p.id = r.target_uuid
             LEFT JOIN profiles q ON q.id = r.requested_by
             WHERE r.status = 'pending' ORDER BY r.requested_at"
        );
    }

    /** @return array<string, mixed> */
    public function decideRequest(array $actor, string $requestId, bool $approve, string $note = ''): array
    {
        $note = trim($note);
        if (mb_strlen($note) > 500) {
            throw new DomainException('Note cannot exceed 500 characters.', 422);
        }
        self::requireSysadmin($actor);
        $req = SupabaseDb::findOne($this->pdo, 'SELECT * FROM role_change_requests WHERE id = :id LIMIT 1', ['id' => $requestId]);
        if ($req === null || $req['status'] !== 'pending') {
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

        SupabaseDb::transaction($this->pdo, function () use ($req, $outcome, $approve, $stillCurrent, $actor, $requestId, $note): void {
            SupabaseDb::update($this->pdo, 'role_change_requests', [
                'status' => $outcome,
                'decided_by' => $actor['id'],
                'decided_at' => gmdate('Y-m-d\TH:i:s\Z'),
            ], ['id' => $requestId]);
            if ($outcome === 'approved') {
                $this->applyRoleInTx($actor, (string) $req['target_uuid'], (string) $req['from_role'], (string) $req['to_role'], (string) $req['reason'], $requestId);
            } else {
                AdminLog::append($this->pdo, $actor, 'role_change_rejected', 'profile', (string) $req['target_uuid'], [
                    'request_id' => $requestId,
                    'to' => $req['to_role'],
                    'note' => $approve && !$stillCurrent ? 'The account\'s role changed since the request was made.' : $note,
                ]);
            }
        });

        if ($approve && !$stillCurrent) {
            throw new DomainException('The account\'s role changed since this request was made, so it was rejected. Make a new request if it is still needed.', 409);
        }
        $req['status'] = $outcome;
        return $req;
    }

    /** @return array<string, mixed> */
    public function setActive(array $actor, string $targetId, bool $active, string $reason): array
    {
        self::requireSysadmin($actor);
        $target = $this->profile($targetId);
        if ($targetId === (string) $actor['id']) {
            throw new DomainException('You cannot deactivate your own account.', 403);
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new DomainException('Give a reason (up to 500 characters, e.g. left the university).', 422);
        }
        if (!$active && AuthMiddleware::normalizeRole((string) $target['role']) === 'sysadmin') {
            $this->assertNotLastSysadmin($targetId);
        }

        SupabaseDb::transaction($this->pdo, function () use ($targetId, $active, $actor, $reason): void {
            SupabaseDb::update($this->pdo, 'profiles', ['is_active' => $active ? 'true' : 'false'], ['id' => $targetId]);
            AdminLog::append($this->pdo, $actor, $active ? 'account_reactivated' : 'account_deactivated', 'profile', $targetId, ['reason' => $reason]);
        });
        return $this->profile($targetId);
    }

    /**
     * Update or clear an existing account's registered email address.
     *
     * @return array<string, mixed>
     */
    public function updateEmail(array $actor, string $targetId, string $rawEmail): array
    {
        self::requireSysadmin($actor);
        $target = $this->profile($targetId);
        $email = self::normalizeOptionalEmail($rawEmail);

        SupabaseDb::transaction($this->pdo, function () use ($targetId, $target, $email, $actor): void {
            SupabaseDb::update($this->pdo, 'profiles', ['email' => $email], ['id' => $targetId]);
            AdminLog::append($this->pdo, $actor, 'account_email_updated', 'profile', $targetId, [
                'institutional_id' => $target['institutional_id'],
                'has_email' => $email !== null,
            ]);
        });

        return $this->profile($targetId);
    }

    public static function normalizeOptionalEmail(string $rawEmail): ?string
    {
        $email = trim($rawEmail);
        if ($email === '') {
            return null;
        }
        if (mb_strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new DomainException('That email address does not look right. You can also leave it blank.', 422);
        }
        $domain = strtolower((string) substr(strrchr($email, '@') ?: '', 1));
        if ($domain === 'invalid' || str_ends_with($domain, '.invalid')) {
            throw new DomainException('Enter a real email address, not an internal .invalid address.', 422);
        }
        return $email;
    }

    private function applyRoleInTx(array $actor, string $targetId, string $from, string $to, string $reason, ?string $requestId): void
    {
        SupabaseDb::update($this->pdo, 'profiles', ['role' => $to], ['id' => $targetId]);
        AdminLog::append($this->pdo, $actor, 'role_changed', 'profile', $targetId, array_filter([
            'from' => $from, 'to' => $to, 'reason' => $reason, 'approved_request' => $requestId,
        ], static fn ($v) => $v !== null));
    }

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

    private function assertNotLastSysadmin(string $targetId): void
    {
        $row = SupabaseDb::findOne(
            $this->pdo,
            "SELECT COUNT(*) AS n FROM profiles WHERE role = 'sysadmin' AND id <> :id AND CAST(is_active AS TEXT) IN ('true', 't', '1')",
            ['id' => $targetId]
        );
        if ((int) ($row['n'] ?? 0) < 1) {
            throw new DomainException('This is the last active system administrator. Appoint another one first.', 422);
        }
    }

    /** @return array<string, mixed> */
    private function profile(string $id): array
    {
        $row = SupabaseDb::findOne($this->pdo, 'SELECT id, full_name, institutional_id, role, department, email, is_active FROM profiles WHERE id = :id LIMIT 1', ['id' => $id]);
        if ($row === null) {
            throw new DomainException('Account not found.', 404);
        }
        return $row;
    }

    public static function requireSysadmin(array $actor): void
    {
        if (AuthMiddleware::normalizeRole((string) ($actor['role'] ?? '')) !== 'sysadmin') {
            throw new DomainException('Only a system administrator can do this.', 403);
        }
    }

    public static function uuid(): string
    {
        return SupabaseDb::uuid();
    }
}
