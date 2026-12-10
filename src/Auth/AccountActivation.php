<?php

declare(strict_types=1);

namespace AmboCMS\Auth;

use AmboCMS\Admin\AdminLog;
use AmboCMS\Admin\RoleManager;
use AmboCMS\Security\AuthMiddleware;
use DomainException;
use PDO;

/**
 * First login, and every login after it.
 *
 * Students here rarely open their university mailbox, so the first credential is a
 * one-time code issued by the sysadmin or the HoD and sent to the person's Telegram or
 * handed to them in person. They redeem it once and choose their own password in the same step.
 *
 * The university portal password is never asked for. A student typing their portal
 * secret into this system would put their grades, registration and mail behind this
 * system's security, and changing it here afterwards would not undo that.
 */
final class AccountActivation
{
    /** No I, L, O or U: nothing a person can misread off a phone screen. */
    private const CODE_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    private const CODE_LENGTH = 10;
    private const CODE_LIFETIME = '+7 days';

    /** Wrong guesses allowed against one code before it is dead. */
    private const MAX_CODE_ATTEMPTS = 5;

    /** Failed sign-in attempts allowed per account before a 5-minute pause. */
    private const MAX_LOGIN_ATTEMPTS = 3;
    private const LOGIN_WINDOW_MINUTES = 5;

    /** Failed activation attempts allowed per account before a pause. */
    private const MAX_ACTIVATE_ATTEMPTS = 6;
    private const ACTIVATE_WINDOW_MINUTES = 15;

    /** Shared network (IP) ceiling so one campus Wi-Fi IP isn't locked by 3 student typos. */
    private const MAX_IP_ATTEMPTS_PER_WINDOW = 15;

    private const MIN_PASSWORD_LENGTH = 8;

    public function __construct(
        private readonly PDO $pdo,
        private readonly AuthDirectory $auth
    ) {
    }

    /**
     * Every timestamp this class writes or compares uses one explicit-UTC format, so the
     * same SQL is correct on Postgres and sorts correctly in the SQLite the tests use.
     */
    private static function stamp(?int $at = null): string
    {
        return gmdate('Y-m-d H:i:sP', $at ?? time());
    }

    // ---------------------------------------------------------------- issuing

    /**
     * Mint a single-use code for someone. Returned once, to be handed to them; only its
     * hash is stored, so this is the only moment the code exists in readable form.
     *
     * @param array<string, mixed> $actor
     * @param string $delivery 'telegram' or 'screen'
     * @return array{code: string, expires_at: string, delivered_to: string, profile: array<string, mixed>}
     */
    public function issueCode(array $actor, string $profileId, string $delivery): array
    {
        $target = $this->profileById($profileId);
        $this->assertMayIssueFor($actor, $target);

        if (in_array((string) $target['role'], RoleManager::SENSITIVE_ROLES, true) && $delivery === 'screen') {
            // Otherwise whoever issues the code could redeem it themselves and become the
            // Disciplinary Committee, the President or another system administrator.
            throw new DomainException(
                'A code for this role has to go to the person\'s own Telegram, not to your screen.',
                422
            );
        }

        return $this->mint($target, $actor, $this->destinationFor($target, $delivery));
    }

    /**
     * The very first administrator's code, minted while the system is being installed.
     *
     * No administrator exists yet to authorise it, so the checks in issueCode() have nobody
     * to check. The caller holds the deployment secret, which already carries the power to
     * change this system's code and read its database, so withholding this code would
     * protect nothing. Every later code goes through issueCode().
     *
     * @return array{code: string, expires_at: string, delivered_to: string, profile: array<string, mixed>}
     */
    public function issueFirstAdministratorCode(string $profileId): array
    {
        $target = $this->profileById($profileId);
        if ((string) $target['role'] !== 'sysadmin') {
            throw new DomainException('This route only starts the first system administrator.', 403);
        }
        return $this->mint($target, ['id' => null, 'role' => 'system'], 'shown once during installation');
    }

    /**
     * @param array<string, mixed> $target
     * @param array<string, mixed> $actor
     * @return array{code: string, expires_at: string, delivered_to: string, profile: array<string, mixed>}
     */
    private function mint(array $target, array $actor, string $destination): array
    {
        $code = $this->generateCode();
        $expiresAt = self::stamp(strtotime(self::CODE_LIFETIME) ?: time());

        $this->pdo->beginTransaction();
        try {
            // One live code per person: issuing a new one retires whatever came before.
            $retire = $this->pdo->prepare('UPDATE activation_codes SET used_at = :now WHERE profile_id = :id AND used_at IS NULL');
            $retire->execute(['now' => self::stamp(), 'id' => $target['id']]);

            $insert = $this->pdo->prepare(
                'INSERT INTO activation_codes (profile_id, code_hash, issued_by, issued_at, expires_at, delivered_to)
                 VALUES (:pid, :hash, :by, :at, :exp, :dest)'
            );
            $insert->execute([
                'pid' => $target['id'],
                'hash' => self::hashCode($code),
                'by' => $actor['id'] ?? null,
                'at' => self::stamp(),
                'exp' => $expiresAt,
                'dest' => $destination,
            ]);

            AdminLog::append($this->pdo, $actor, 'activation_code_issued', 'profile', (string) $target['id'], [
                'institutional_id' => $target['institutional_id'],
                'role' => $target['role'],
                'sent_to' => $destination,
            ]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return [
            'code' => $code,
            'expires_at' => $expiresAt,
            'delivered_to' => $destination,
            'profile' => [
                'id' => (string) $target['id'],
                'full_name' => (string) $target['full_name'],
                'institutional_id' => (string) $target['institutional_id'],
                'role' => (string) $target['role'],
                'email' => (string) ($target['email'] ?? ''),
                'telegram_chat_id' => (string) ($target['telegram_chat_id'] ?? ''),
            ],
        ];
    }

    // ------------------------------------------------------------- activating

    /**
     * Redeem a code and set a password. Returns a signed-in session.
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
            // Burn an attempt, and kill the code once it has been guessed at enough.
            $attempts = (int) $row['attempts'] + 1;
            $bump = $this->pdo->prepare(
                'UPDATE activation_codes SET attempts = :n, used_at = CASE WHEN :n2 >= :max THEN :now ELSE used_at END WHERE id = :id'
            );
            $bump->execute([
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
            // The login was never created for this profile, so there is nothing to set a
            // password on. Say so plainly rather than pretending the code was wrong.
            throw new DomainException(
                'This account is not finished yet. Ask University ICT to set up its login, then use your code.',
                409
            );
        }

        $this->auth->setPassword($authUserId, $newPassword);

        $finish = $this->pdo->prepare('UPDATE activation_codes SET used_at = :now WHERE id = :id');
        $finish->execute(['now' => self::stamp(), 'id' => $row['id']]);
        $mark = $this->pdo->prepare('UPDATE profiles SET activated_at = COALESCE(activated_at, :now) WHERE id = :id');
        $mark->execute(['now' => self::stamp(), 'id' => $profile['id']]);

        $this->recordAttempt($identifier, 'activate', true, $clientIp);

        $session = $this->auth->signIn($authEmail, $newPassword);
        if ($session === null) {
            throw new DomainException('Your password was set. Please sign in with it now.', 409);
        }

        return ['session' => $session, 'user' => self::publicUser($profile)];
    }

    // ---------------------------------------------------------------- signing in

    /**
     * Sign in with institutional ID and password (including the initial temporary
     * password printed on a user's paper). If must_change_password is true, the
     * frontend enforces a popup requiring the user to set a new personal password.
     *
     * @return array{session: array<string, mixed>, user: array<string, mixed>, must_change_password: bool}
     */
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
        return [
            'session' => $session,
            'user' => $user,
            'must_change_password' => (bool) $user['must_change_password'],
        ];
    }

    /**
     * Change the signed-in user's password and clear must_change_password.
     *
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

        $mark = $this->pdo->prepare(
            'UPDATE profiles SET must_change_password = false, temp_password = NULL, activated_at = COALESCE(activated_at, :now) WHERE id = :id'
        );
        $mark->execute(['now' => self::stamp(), 'id' => $profile['id']]);

        AdminLog::append($this->pdo, $actor, 'password_changed', 'profile', (string) $profile['id'], [
            'institutional_id' => $profile['institutional_id'],
        ]);

        $updated = $this->profileById((string) $profile['id']);
        $session = $this->auth->signIn($authEmail, $newPassword);

        return [
            'session' => $session,
            'user' => self::publicUser($updated),
            'must_change_password' => false,
        ];
    }

    /**
     * Issue or reset a temporary password for a user (to be printed on paper or sent
     * via Telegram) and require them to change it on their next login.
     *
     * @param array<string, mixed> $actor
     * @return array{password: string, delivered_to: string, profile: array<string, mixed>}
     */
    public function issueTemporaryPassword(array $actor, string $profileId, string $delivery = 'screen'): array
    {
        $target = $this->profileById($profileId);
        $this->assertMayIssueFor($actor, $target);

        return $this->mintTemporaryPassword($target, $actor, $this->destinationFor($target, $delivery));
    }

    /**
     * Issue the initial temporary password for the first system administrator during
     * installation (guarded by CRON_SECRET in bootstrap.php) so they can sign in via
     * login.html and set their own password on the forced prompt.
     *
     * @return array{password: string, delivered_to: string, profile: array<string, mixed>}
     */
    public function issueFirstAdministratorTemporaryPassword(string $profileId): array
    {
        $target = $this->profileById($profileId);
        if ((string) $target['role'] !== 'sysadmin') {
            throw new DomainException('This route only starts the first system administrator.', 403);
        }

        return $this->mintTemporaryPassword($target, ['id' => null, 'role' => 'system'], 'shown once during installation');
    }

    /**
     * @param array<string, mixed> $target
     * @param array<string, mixed> $actor
     * @return array{password: string, delivered_to: string, profile: array<string, mixed>}
     */
    private function mintTemporaryPassword(array $target, array $actor, string $destination): array
    {
        $tempPassword = self::generateTemporaryPassword();
        $authUserId = (string) ($target['auth_user_id'] ?? '');
        $authEmail = (string) ($target['auth_email'] ?? '');

        if ($authUserId === '') {
            if ($authEmail === '') {
                $authEmail = SupabaseAuthAdmin::authEmailFor((string) $target['institutional_id']);
            }
            $authUserId = $this->auth->createUser($authEmail, $tempPassword, [
                'full_name' => (string) $target['full_name'],
            ]);
            $stmt = $this->pdo->prepare(
                'UPDATE profiles SET auth_email = :email, auth_user_id = :auth_id, temp_password = :temp_pwd, must_change_password = true WHERE id = :id'
            );
            $stmt->execute([
                'email' => $authEmail,
                'auth_id' => $authUserId,
                'temp_pwd' => $tempPassword,
                'id' => $target['id'],
            ]);
        } else {
            $this->auth->setPassword($authUserId, $tempPassword);
            $stmt = $this->pdo->prepare('UPDATE profiles SET temp_password = :temp_pwd, must_change_password = true WHERE id = :id');
            $stmt->execute(['temp_pwd' => $tempPassword, 'id' => $target['id']]);
        }

        AdminLog::append($this->pdo, $actor, 'temporary_password_issued', 'profile', (string) $target['id'], [
            'institutional_id' => $target['institutional_id'],
            'role' => $target['role'],
            'sent_to' => $destination,
        ]);

        return [
            'password' => $tempPassword,
            'delivered_to' => $destination,
            'profile' => [
                'id' => (string) $target['id'],
                'full_name' => (string) $target['full_name'],
                'institutional_id' => (string) $target['institutional_id'],
                'role' => (string) $target['role'],
                'email' => (string) ($target['email'] ?? ''),
                'telegram_chat_id' => (string) ($target['telegram_chat_id'] ?? ''),
            ],
        ];
    }

    // ------------------------------------------------------------------ guards

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $target
     */
    private function assertMayIssueFor(array $actor, array $target): void
    {
        $actorRole = AuthMiddleware::normalizeRole((string) ($actor['role'] ?? ''));
        if ($actorRole === 'sysadmin') {
            return;
        }

        // A HoD can get their own department's students and teachers started without
        // waiting for ICT, but cannot touch an account that judges or administers.
        if ($actorRole === 'hod'
            && in_array((string) $target['role'], ['student', 'teacher'], true)
            && strcasecmp((string) $target['department'], (string) ($actor['department'] ?? '')) === 0) {
            return;
        }

        throw new DomainException('You cannot issue an activation code for this account.', 403);
    }

    /**
     * @param array<string, mixed> $target
     */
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

    /**
     * Enforce password policy: minimum 8 characters, at least one number,
     * one capital letter, one special character, and not equal to the user's ID.
     *
     * @param array<string, mixed> $profile
     */
    private function assertPasswordIsUsable(string $password, array $profile): void
    {
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new DomainException('Your password needs at least ' . self::MIN_PASSWORD_LENGTH . ' characters.', 422);
        }
        if (mb_strlen($password) > 200) {
            throw new DomainException('That password is too long.', 422);
        }
        if (preg_match('/[0-9]/', $password) !== 1) {
            throw new DomainException('Your password must include at least one number.', 422);
        }
        if (preg_match('/[A-Z]/', $password) !== 1) {
            throw new DomainException('Your password must include at least one capital letter.', 422);
        }
        if (preg_match('/[^a-zA-Z0-9]/', $password) !== 1) {
            throw new DomainException('Your password must include at least one special character.', 422);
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
            throw new DomainException(
                'Too many wrong attempts (3 of 3). Wait ' . self::LOGIN_WINDOW_MINUTES . ' minutes and try again.',
                429
            );
        }

        $word = $remaining === 1 ? 'attempt' : 'attempts';
        throw new DomainException(
            "{$wrongPair} Warning: {$remaining} {$word} left before a " . self::LOGIN_WINDOW_MINUTES . '-minute wait.',
            401
        );
    }

    private function assertNotThrottled(string $identifier, string $kind, string $clientIp): void
    {
        $windowMinutes = $kind === 'login' ? self::LOGIN_WINDOW_MINUTES : self::ACTIVATE_WINDOW_MINUTES;
        $maxAccount = $kind === 'login' ? self::MAX_LOGIN_ATTEMPTS : self::MAX_ACTIVATE_ATTEMPTS;

        $idFailures = $this->countRecentFailures($identifier, $kind, $windowMinutes, resetOnSuccess: $kind === 'login');
        if ($idFailures >= $maxAccount) {
            throw new DomainException(
                "Too many attempts. Wait {$windowMinutes} minutes and try again.",
                429
            );
        }

        if ($clientIp !== '') {
            $ipFailures = $this->countRecentFailures('ip:' . $clientIp, $kind, $windowMinutes, resetOnSuccess: false);
            if ($ipFailures >= self::MAX_IP_ATTEMPTS_PER_WINDOW) {
                throw new DomainException(
                    "Too many attempts from this network. Wait {$windowMinutes} minutes and try again.",
                    429
                );
            }
        }
    }

    private function countRecentFailures(string $identifier, string $kind, int $windowMinutes, bool $resetOnSuccess): int
    {
        $since = self::stamp(time() - ($windowMinutes * 60));
        $lastOkId = 0;
        if ($resetOnSuccess) {
            $okStmt = $this->pdo->prepare(
                'SELECT COALESCE(MAX(id), 0) AS last_ok_id FROM auth_attempts
                 WHERE kind = :kind AND succeeded AND identifier = :id AND attempted_at > :since'
            );
            $okStmt->execute(['kind' => $kind, 'id' => $identifier, 'since' => $since]);
            $lastOkId = (int) ($okStmt->fetch()['last_ok_id'] ?? 0);
        }

        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) AS n FROM auth_attempts
             WHERE kind = :kind AND NOT succeeded AND attempted_at > :since AND identifier = :id AND id > :last_ok_id'
        );
        $stmt->execute(['kind' => $kind, 'since' => $since, 'id' => $identifier, 'last_ok_id' => $lastOkId]);
        return (int) ($stmt->fetch()['n'] ?? 0);
    }

    private function recordAttempt(string $identifier, string $kind, bool $succeeded, string $clientIp): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO auth_attempts (identifier, kind, succeeded, attempted_at) VALUES (:id, :kind, :ok, :at)'
        );
        $stmt->execute(['id' => $identifier, 'kind' => $kind, 'ok' => $succeeded ? 1 : 0, 'at' => self::stamp()]);
        if ($clientIp !== '') {
            $stmt->execute(['id' => 'ip:' . $clientIp, 'kind' => $kind, 'ok' => $succeeded ? 1 : 0, 'at' => self::stamp()]);
        }
    }

    // ------------------------------------------------------------------ lookups

    /**
     * @return array<string, mixed>|null
     */
    private function profileByInstitutionalId(string $identifier): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM profiles WHERE lower(institutional_id) = lower(:id) LIMIT 1');
        $stmt->execute(['id' => $identifier]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function profileById(string $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM profiles WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new DomainException('That account was not found.', 404);
        }
        return $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function liveCodeFor(string $profileId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM activation_codes
             WHERE profile_id = :pid AND used_at IS NULL AND expires_at > :now AND attempts < :max
             ORDER BY issued_at DESC LIMIT 1'
        );
        $stmt->execute(['pid' => $profileId, 'now' => self::stamp(), 'max' => self::MAX_CODE_ATTEMPTS]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $profile
     */
    private function isActive(array $profile): bool
    {
        return !array_key_exists('is_active', $profile)
            || !in_array($profile['is_active'], [false, 0, '0', 'f', 'false'], true);
    }

    // ------------------------------------------------------------------- codes

    private function generateCode(): string
    {
        $chars = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $chars .= self::CODE_ALPHABET[random_int(0, 31)];
        }
        return substr($chars, 0, 5) . '-' . substr($chars, 5, 5);
    }

    /** Accepts what a person actually types: any case, spaces, and O/I/L for 0/1/1. */
    public static function normalizeCode(string $raw): string
    {
        $compact = strtoupper((string) preg_replace('/[\s\-_]+/', '', $raw));
        $compact = strtr($compact, ['O' => '0', 'I' => '1', 'L' => '1']);
        if (strlen($compact) !== self::CODE_LENGTH) {
            return $compact;
        }
        return substr($compact, 0, 5) . '-' . substr($compact, 5, 5);
    }

    /**
     * The code is 50 bits of randomness, single-use and short-lived, so a fast hash is the
     * right tool: there is no low-entropy secret here for an offline guesser to find.
     */
    private static function hashCode(string $code): string
    {
        return hash('sha256', self::normalizeCode($code));
    }

    /**
     * Generate a readable 10-character temporary password for paper distribution
     * that satisfies the password policy (upper, lower, digit, special char).
     */
    public static function generateTemporaryPassword(): string
    {
        $upper = 'ABCDEFGHJKMNPQRSTUVWXYZ';
        $lower = 'abcdefghjkmnpqrstuvwxyz';
        $digits = '23456789';
        $special = '!@#$%&*?';
        $all = $upper . $lower . $digits . $special;

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $special[random_int(0, strlen($special) - 1)],
        ];
        for ($i = 4; $i < 10; $i++) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }
        return implode('', $chars);
    }

    /**
     * @param array<string, mixed> $profile
     */
    public static function requiresPasswordChange(array $profile): bool
    {
        if (array_key_exists('must_change_password', $profile)) {
            return !in_array($profile['must_change_password'], [false, 0, '0', 'f', 'false', null, ''], true);
        }
        return ($profile['activated_at'] ?? null) === null;
    }

    /**
     * What the browser is told about the signed-in person. No auth_email, which is an
     * internal detail, and nothing else the pages do not need.
     *
     * @param array<string, mixed> $profile
     * @return array<string, mixed>
     */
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
