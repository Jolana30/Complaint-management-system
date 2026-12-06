<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Auth\AccountActivation;
use AmboCMS\Auth\SupabaseAuthAdmin;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\ClientAddress;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    JsonResponse::error('Method not allowed.', 405);
}

try {
    $body = JsonResponse::readJsonBody();
    $pdo = SupabaseDb::connection();
    $activation = new AccountActivation($pdo, new SupabaseAuthAdmin(new CurlHttpClient()));

    $result = $activation->activate(
        (string) ($body['institutional_id'] ?? ''),
        (string) ($body['code'] ?? ''),
        (string) ($body['password'] ?? ''),
        ClientAddress::current()
    );

    JsonResponse::send(['ok' => true] + $result);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
