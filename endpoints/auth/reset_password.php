<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Auth\AccountActivation;
use AmboCMS\Auth\SupabaseAuthAdmin;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\ClientAddress;

Endpoint::run('POST', static function ($pdo): array {
    $body = JsonResponse::readJsonBody();
    return (new AccountActivation($pdo, new SupabaseAuthAdmin(new CurlHttpClient())))->resetPassword(
        (string) ($body['institutional_id'] ?? ''),
        (string) ($body['code'] ?? ''),
        (string) ($body['new_password'] ?? ($body['password'] ?? '')),
        ClientAddress::current()
    );
}, auth: false);
