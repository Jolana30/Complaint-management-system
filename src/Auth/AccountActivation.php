<?php

declare(strict_types=1);

namespace AmboCMS\Auth;

use AmboCMS\Admin\AdminLog;
use AmboCMS\Admin\RoleManager;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Security\AuthMiddleware;
use DomainException;
use PDO;

/**
 * Activation codes, temporary passwords, login throttling, and password management.
 */
final class AccountActivation
{
    /** No I, L, O or U: nothing a person can misread off a phone screen. */
    private const CODE_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    private const CODE_LENGTH = 10;
    private const CODE_LIFETIME = '+7 days';
    private const MAX_CODE_ATTEMPTS = 5;
    private const MAX_LOGIN_ATTEMPTS = 3;
    private const LOGIN_WINDOW_MINUTES = 5;
    private const MAX_ACTIVATE_ATTEMPTS = 6;
    private const ACTIVATE_WINDOW_MINUTES = 15;
    private const MAX_IP_ATTEMPTS_PER_WINDOW = 15;
    private const MIN_PASSWORD_LENGTH = 8;

    public function __construct(
        private readonly PDO $pdo,
        private readonly AuthDirectory $auth
    ) {
    }

    private static function stamp(?int $at = null): string
    {
        return gmdate('Y-m-d H:i:sP', $at ?? time());
    }

    /**
     * @param array<string, mixed> $actor
     * @return array{code: string, expires_at: string, delivered_to: string, profile: array<string, mixed>}
     */
    public function issueCode(array $actor, string $profileId, string $delivery): array
    {
        $target = $this->profileById($profileId);
        $this->assertMayIssueFor($actor, $target);
        if (in_array((string) $target['role'], RoleManager::SENSITIVE_ROLES, true) && $delivery === 'screen') {
            throw new DomainException(
                'A code for this role has to go to the person\'s own Telegram, not to your screen.',
                422
            );
        }
        return $this->mint($target, $actor, $this->destinationFor($target, $delivery));
    }

    /** @return array{code: string, expires_at: string, delivered_to: string, profile: array<string, mixed>} */
    public function issueFirstAdministratorCode(string $profileId): array
    {
        return $this->mint($this->firstAdminProfile($profileId), ['id' => null, 'role' => 'system'], 'shown once during installation');
    }

    /** @return array{code: string, expires_at: string, delivered_to: string, profile: array<string, mixed>} */
    private function mint(array $target, array $actor, string $destination): array
    {
        $code = $this->generateCode();
        $expiresAt = self::stamp(strtotime(self::CODE_LIFETIME) ?: time());

        SupabaseDb::transaction($this->pdo, function () use ($target, $code, $expiresAt, $actor, $destination): void {
            SupabaseDb::update($this->pdo, 'activation_codes', ['used_at' => self::stamp()], ['profile_id' => $target['id'], 'used_at' => null]);
            SupabaseDb::insert($this->pdo, 'activation_codes', [
                'profile_id' => $target['id'],
                'code_hash' => self::hashCode($code),
                'issued_by' => $actor['id'] ?? null,
                'issued_at' => self::stamp(),
                'expires_at' => $expiresAt,
                'delivered_to' => $destination,
            ]);
            AdminLog::append($this->pdo, $actor, 'activation_code_issued', 'profile', (string) $target['id'], [
                'institutional_id' => $target['institutional_id'],
                'role' => $target['role'],
                'sent_to' => $destination,
            ]);
        });

        return [
            'code' => $code,
            'expires_at' => $expiresAt,
            'delivered_to' => $destination,
            'profile' => self::profileSummary($target),
        ];
    }

    /**
     * Redeem an activation code and set a password. Returns a signed-in session.
     *
     * @return array{session: array<string, mixed>, user: array<string, mixed>}
     */
    public function activate(string $institutionalId, string $code, string $newPassword, string $clientIp = ''): array
    {
        $identifier = strtolower(trim($institutionalId));
        $this->assertNotThrottled($identifier, 'activate', $clientIp);

        $profile = $this->profileByInstitutionalId($identifier);
        $wrongPair = 'That ID and code do not match. Check both, or ask your department for a new code.';
        if ($profile === null || !$this->isActive($profile)) {
            $this->recordAttempt($identifier, 'activate', false, $clientIp);
            throw new DomainException($wrongPair, 401);
        }

        $this->assertPasswordIsUsable($newPassword, $profile);

        $row = $this->liveCodeFor((string) $profile['id']);
        if ($row === null) {
            $this->recordAttempt($identifier, 'activate', false, $clientIp);
            throw new DomainException($wrongPair, 401);
        }

        if (!hash_equals((string) $row['code_hash'], self::hashCode(self::normalizeCode($code)))) {
            $attempts = (int) $row['attempts'] + 1;
            $this->pdo->prepare(
                'UPDATE activation_codes SET attempts = :n, used_at = CASE WHEN :n2 >= :max THEN :now ELSE used_at END WHERE id = :id'
            )->execute([
                'n' => $attempts,
                'n2' => $attempts,
                'max' => self::MAX_CODE_ATTEMPTS,
                'now' => self::stamp(),
                'id' => $row['id'],
            ]);
            $this->recordAttempt($identifier, 'activate', false, $clientIp);
            throw new DomainException($wrongPair, 401);
        }

        $authEmail = (string) ($profile['auth_email'] ?? '');
        $authUserId = (string) ($profile['auth_user_id'] ?? '');
        if ($authEmail === '' || $authUserId === '') {
            throw new DomainException('This account is not finished yet. Ask University ICT to set up its login, then use your code.', 409);
        }

        $this->auth->setPassword($authUserId, $newPassword);
        $now = self::stamp();
        SupabaseDb::update($this->pdo, 'activation_codes', ['used_at' => $now], ['id' => $row['id']]);
        SupabaseDb::exec($this->pdo, 'UPDATE profiles SET activated_at = COALESCE(activated_at, :now) WHERE id = :id', ['now' => $now, 'id' => $profile['id']]);
        $this->recordAttempt($identifier, 'activate', true, $clientIp);

        $session = $this->auth->signIn($authEmail, $newPassword);
        if ($session === null) {
            throw new DomainException('Your password was set. Please sign in with it now.', 409);
        }
        return ['session' => $session, 'user' => self::publicUser($profile)];
    }

    /** @return array{session: array<string, mixed>, user: array<string, mixed>, must_change_password: bool} */
    public function login(string $institutionalId, string $password, string $clientIp = ''): array
    {
        $identifier = strtolower(trim($institutionalId));
        $this->assertNotThrottled($identifier, 'login', $clientIp);

        $profile = $this->profileByInstitutionalId($identifier);
        $wrongPair = 'That ID and password do not match.';
        if ($profile === null || !$this->isActive($profile)) {
            $this->failLoginAttempt($identifier, $clientIp, $wrongPair);
        }

        $authEmail = (string) ($profile['auth_email'] ?? '');
        $session = $authEmail === '' ? null : $this->auth->signIn($authEmail, $password);
        if ($session === null) {
            $this->failLoginAttempt($identifier, $clientIp, $wrongPair);
        }

        $this->recordAttempt($identifier, 'login', true, $clientIp);
        $user = self::publicUser($profile);
        return ['session' => $session, 'user' => $user, 'must_change_password' => (bool) $user['must_change_password']];
    }

    /**
     * @param array<string, mixed> $actor
     * @return array{session: array<string, mixed>|null, user: array<string, mixed>, must_change_password: bool}
     */
    public function changePassword(array $actor, string $newPassword, ?string $currentPassword = null): array
    {
        $profile = $this->profileById((string) ($actor['id'] ?? ''));
        if (!$this->isActive($profile)) {
            throw new DomainException('This account is not active.', 401);
        }
        $this->assertPasswordIsUsable($newPassword, $profile);

        $authEmail = (string) ($profile['auth_email'] ?? '');
        $authUserId = (string) ($profile['auth_user_id'] ?? '');
        if ($authEmail === '' || $authUserId === '') {
            throw new DomainException('This account is not configured for login yet.', 409);
        }
        if ($currentPassword !== null && $currentPassword !== '') {
            if ($newPassword === $currentPassword) {
                throw new DomainException('Choose a new password that is different from your current password.', 422);
            }
            if ($this->auth->signIn($authEmail, $currentPassword) === null) {
                throw new DomainException('Your current password is incorrect.', 401);
            }
        }

        $this->auth->setPassword($authUserId, $newPassword);
        SupabaseDb::exec(
            $this->pdo,
            'UPDATE profiles SET must_change_password = false, temp_password = NULL, activated_at = COALESCE(activated_at, :now) WHERE id = :id',
            ['now' => self::stamp(), 'id' => $profile['id']]
        );

        AdminLog::append($this->pdo, $actor, 'password_changed', 'profile', (string) $profile['id'], [
            'institutional_id' => $profile['institutional_id'],
        ]);

        return [
            'session' => $this->auth->signIn($authEmail, $newPassword),
            'user' => self::publicUser($this->profileById((string) $profile['id'])),
            'must_change_password' => false,
        ];
    }

    /**
     * @param array<string, mixed> $actor
     * @return array{password: string, delivered_to: string, profile: array<string, mixed>}
     */
    public function issueTemporaryPassword(array $actor, string $profileId, string $delivery = 'screen'): array
    {
        $target = $this->profileById($profileId);
        $this->assertMayIssueFor($actor, $target);
        return $this->mintTemporaryPassword($target, $actor, $this->destinationFor($target, $delivery));
    }

    /** @return array{password: string, delivered_to: string, profile: array<string, mixed>} */
    public function issueFirstAdministratorTemporaryPassword(string $profileId): array
    {
        return $this->mintTemporaryPassword($this->firstAdminProfile($profileId), ['id' => null, 'role' => 'system'], 'shown once during installation');
    }

    /** @return array{password: string, delivered_to: string, profile: array<string, mixed>} */
    private function mintTemporaryPassword(array $target, array $actor, string $destination): array
    {
        $tempPassword = self::generateTemporaryPassword();
        $authUserId = (string) ($target['auth_user_id'] ?? '');
        $authEmail = (string) ($target['auth_email'] ?? '');

        if ($authUserId === '') {
            if ($authEmail === '') {
                $authEmail = SupabaseAuthAdmin::authEmailFor((string) $target['institutional_id']);
            }
            $authUserId = $this->auth->createUser($authEmail, $tempPassword, ['full_name' => (string) $target['full_name']]);
            $patch = ['auth_email' => $authEmail, 'auth_user_id' => $authUserId, 'temp_password' => $tempPassword];
        } else {
            $this->auth->setPassword($authUserId, $tempPassword);
            $patch = ['temp_password' => $tempPassword];
        }
        SupabaseDb::update($this->pdo, 'profiles', $patch + ['must_change_password' => 'true'], ['id' => $target['id']]);

        AdminLog::append($this->pdo, $actor, 'temporary_password_issued', 'profile', (string) $target['id'], [
            'institutional_id' => $target['institutional_id'],
            'role' => $target['role'],
            'sent_to' => $destination,
        ]);

        return [
            'password' => $tempPassword,
            'delivered_to' => $destination,
            'profile' => self::profileSummary($target),
        ];
    }

    /** @return array<string, mixed> */
    private function firstAdminProfile(string $profileId): array
    {
        $target = $this->profileById($profileId);
        if ((string) $target['role'] !== 'sysadmin') {
            throw new DomainException('This route only starts the first system administrator.', 403);
        }
        return $target;
    }

    /** @return array<string, string> */
    private static function profileSummary(array $target): array
    {
        return [
            'id' => (string) $target['id'],
            'full_name' => (string) $target['full_name'],
            'institutional_id' => (string) $target['institutional_id'],
            'role' => (string) $target['role'],
            'email' => (string) ($target['email'] ?? ''),
            'telegram_chat_id' => (string) ($target['telegram_chat_id'] ?? ''),
        ];
    }

    private function assertMayIssueFor(array $actor, array $target): void
    {
        $actorRole = AuthMiddleware::normalizeRole((string) ($actor['role'] ?? ''));
        if ($actorRole === 'sysadmin') {
            return;
        }
        if ($actorRole === 'hod'
            && in_array((string) $target['role'], ['student', 'teacher'], true)
            && strcasecmp((string) $target['department'], (string) ($actor['department'] ?? '')) === 0) {
            return;
        }
        throw new DomainException('You cannot issue an activation code for this account.', 403);
    }

    private function destinationFor(array $target, string $delivery): string
    {
        return match ($delivery) {
            'telegram' => ((string) ($target['telegram_chat_id'] ?? '')) !== ''
                ? 'Telegram'
                : throw new DomainException('This person has not linked Telegram, so the code cannot be sent there.', 422),
            'email' => trim((string) ($target['email'] ?? '')) !== ''
                ? trim((string) $target['email'])
                : throw new DomainException('This person does not have an email address on file.', 422),
            'screen' => 'shown on screen',
            default => throw new DomainException('Choose how the temporary password should reach them.', 422),
        };
    }

    private function assertPasswordIsUsable(string $password, array $profile): void
    {
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new DomainException('Your password needs at least ' . self::MIN_PASSWORD_LENGTH . ' characters.', 422);
        }
        if (mb_strlen($password) > 200) {
            throw new DomainException('That password is too long.', 422);
        }
        foreach ([
            ['/[0-9]/', 'number'],
            ['/[A-Z]/', 'capital letter'],
            ['/[^a-zA-Z0-9]/', 'special character'],
        ] as [$rx, $label]) {
            if (preg_match($rx, $password) !== 1) {
                throw new DomainException("Your password must include at least one {$label}.", 422);
            }
        }
        $flat = strtolower(preg_replace('/[^a-z0-9]/i', '', $password) ?? '');
        $idFlat = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) ($profile['institutional_id'] ?? '')) ?? '');
        if ($flat !== '' && $idFlat !== '' && $flat === $idFlat) {
            throw new DomainException('Choose something harder to guess than your ID.', 422);
        }
    }

    private function failLoginAttempt(string $identifier, string $clientIp, string $wrongPair): never
    {
        $this->recordAttempt($identifier, 'login', false, $clientIp);
        $failed = $this->countRecentFailures($identifier, 'login', self::LOGIN_WINDOW_MINUTES, resetOnSuccess: true);
        $remaining = self::MAX_LOGIN_ATTEMPTS - $failed;
        if ($remaining <= 0) {
            throw new DomainException('Too many wrong attempts (3 of 3). Wait ' . self::LOGIN_WINDOW_MINUTES . ' minutes and try again.', 429);
        }
        $word = $remaining === 1 ? 'attempt' : 'attempts';
        throw new DomainException("{$wrongPair} Warning: {$remaining} {$word} left before a " . self::LOGIN_WINDOW_MINUTES . '-minute wait.', 401);
    }

    private function assertNotThrottled(string $identifier, string $kind, string $clientIp): void
    {
        $windowMinutes = $kind === 'login' ? self::LOGIN_WINDOW_MINUTES : self::ACTIVATE_WINDOW_MINUTES;
        $maxAccount = $kind === 'login' ? self::MAX_LOGIN_ATTEMPTS : self::MAX_ACTIVATE_ATTEMPTS;

        if ($this->countRecentFailures($identifier, $kind, $windowMinutes, resetOnSuccess: $kind === 'login') >= $maxAccount) {
            throw new DomainException("Too many attempts. Wait {$windowMinutes} minutes and try again.", 429);
        }
        if ($clientIp !== '' && $this->countRecentFailures('ip:' . $clientIp, $kind, $windowMinutes, resetOnSuccess: false) >= self::MAX_IP_ATTEMPTS_PER_WINDOW) {
            throw new DomainException("Too many attempts from this network. Wait {$windowMinutes} minutes and try again.", 429);
        }
    }

    private function countRecentFailures(string $identifier, string $kind, int $windowMinutes, bool $resetOnSuccess): int
    {
        $since = self::stamp(time() - ($windowMinutes * 60));
        $lastOkId = 0;
        if ($resetOnSuccess) {
            $okRow = SupabaseDb::findOne(
                $this->pdo,
                'SELECT COALESCE(MAX(id), 0) AS last_ok_id FROM auth_attempts
                 WHERE kind = :kind AND succeeded AND identifier = :id AND attempted_at > :since',
                ['kind' => $kind, 'id' => $identifier, 'since' => $since]
            );
            $lastOkId = (int) ($okRow['last_ok_id'] ?? 0);
        }

        $row = SupabaseDb::findOne(
            $this->pdo,
            'SELECT COUNT(*) AS n FROM auth_attempts
             WHERE kind = :kind AND NOT succeeded AND attempted_at > :since AND identifier = :id AND id > :last_ok_id',
            ['kind' => $kind, 'since' => $since, 'id' => $identifier, 'last_ok_id' => $lastOkId]
        );
        return (int) ($row['n'] ?? 0);
    }

    private function recordAttempt(string $identifier, string $kind, bool $succeeded, string $clientIp): void
    {
        $at = self::stamp();
        $ok = $succeeded ? 1 : 0;
        SupabaseDb::insert($this->pdo, 'auth_attempts', ['identifier' => $identifier, 'kind' => $kind, 'succeeded' => $ok, 'attempted_at' => $at]);
        if ($clientIp !== '') {
            SupabaseDb::insert($this->pdo, 'auth_attempts', ['identifier' => 'ip:' . $clientIp, 'kind' => $kind, 'succeeded' => $ok, 'attempted_at' => $at]);
        }
    }

    /** @return array<string, mixed>|null */
    private function profileByInstitutionalId(string $identifier): ?array
    {
        return SupabaseDb::findOne($this->pdo, 'SELECT * FROM profiles WHERE lower(institutional_id) = lower(:id) LIMIT 1', ['id' => $identifier]);
    }

    /** @return array<string, mixed> */
    private function profileById(string $id): array
    {
        $row = SupabaseDb::findOne($this->pdo, 'SELECT * FROM profiles WHERE id = :id LIMIT 1', ['id' => $id]);
        if ($row === null) {
            throw new DomainException('That account was not found.', 404);
        }
        return $row;
    }

    /** @return array<string, mixed>|null */
    private function liveCodeFor(string $profileId): ?array
    {
        return SupabaseDb::findOne(
            $this->pdo,
            'SELECT * FROM activation_codes
             WHERE profile_id = :pid AND used_at IS NULL AND expires_at > :now AND attempts < :max
             ORDER BY issued_at DESC LIMIT 1',
            ['pid' => $profileId, 'now' => self::stamp(), 'max' => self::MAX_CODE_ATTEMPTS]
        );
    }

    private function isActive(array $profile): bool
    {
        return SupabaseDb::isActiveFlag($profile);
    }

    private function generateCode(): string
    {
        $chars = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $chars .= self::CODE_ALPHABET[random_int(0, 31)];
        }
        return substr($chars, 0, 5) . '-' . substr($chars, 5, 5);
    }

    public static function normalizeCode(string $raw): string
    {
        $compact = strtr(strtoupper((string) preg_replace('/[\s\-_]+/', '', $raw)), ['O' => '0', 'I' => '1', 'L' => '1']);
        return strlen($compact) === self::CODE_LENGTH ? substr($compact, 0, 5) . '-' . substr($compact, 5, 5) : $compact;
    }

    private static function hashCode(string $code): string
    {
        return hash('sha256', self::normalizeCode($code));
    }

    public static function generateTemporaryPassword(): string
    {
        $sets = ['ABCDEFGHJKMNPQRSTUVWXYZ', 'abcdefghjkmnpqrstuvwxyz', '23456789', '!@#$%&*?'];
        $all = implode('', $sets);
        $chars = array_map(static fn (string $s): string => $s[random_int(0, strlen($s) - 1)], $sets);
        for ($i = 4; $i < 10; $i++) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }
        return implode('', $chars);
    }

    public static function requiresPasswordChange(array $profile): bool
    {
        if (array_key_exists('must_change_password', $profile)) {
            return !in_array($profile['must_change_password'], [false, 0, '0', 'f', 'false', null, ''], true);
        }
        return ($profile['activated_at'] ?? null) === null;
    }

    /** @return array<string, mixed> */
    public static function publicUser(array $profile): array
    {
        return [
            'id' => (string) $profile['id'],
            'name' => (string) $profile['full_name'],
            'role' => AuthMiddleware::normalizeRole((string) $profile['role']),
            'institutional_id' => (string) $profile['institutional_id'],
            'department' => (string) ($profile['department'] ?? ''),
            'must_change_password' => self::requiresPasswordChange($profile),
        ];
    }
}
