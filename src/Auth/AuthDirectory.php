<?php

declare(strict_types=1);

namespace AmboCMS\Auth;

/**
 * Where logins and passwords actually live. Supabase Auth in production; a stand-in
 * in the tests, so the rules around activation can be exercised without the network.
 */
interface AuthDirectory
{
    /**
     * Create a login and return its user id. The profile row must be created with that
     * same id: the whole system keys a person off it.
     *
     * @param array<string, string> $metadata
     */
    public function createUser(string $email, string $password, array $metadata = []): string;

    public function setPassword(string $userId, string $password): void;

    /**
     * Null when the address and password do not match. Throws only when the login service
     * itself is unreachable, so a caller can tell that apart from a wrong password.
     *
     * @return array{access_token: string, refresh_token: string, expires_at: int, user_id: string}|null
     */
    public function signIn(string $email, string $password): ?array;
}
