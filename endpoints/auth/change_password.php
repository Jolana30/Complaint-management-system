<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Auth\AccountActivation;
use AmboCMS\Auth\SupabaseAuthAdmin;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;

Endpoint::run('POST', static function ($pdo, $actor): array {
    $body = JsonResponse::readJsonBody();
    return (new AccountActivation($pdo, new SupabaseAuthAdmin(new CurlHttpClient())))->changePassword(
        $actor,
        (string) ($body['new_password'] ?? ''),
        isset($body['current_password']) ? (string) $body['current_password'] : null
    );
});
