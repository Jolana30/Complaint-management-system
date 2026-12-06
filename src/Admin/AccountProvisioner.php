<?php

declare(strict_types=1);

namespace AmboCMS\Admin;

/**
 * Creates the login for a new account and returns its user ID.
 */
interface AccountProvisioner
{
    /**
     * @param array<string, string> $profile full_name, institutional_id, department
     * @return string the new user's UUID
     */
    public function invite(string $email, array $profile): string;
}
