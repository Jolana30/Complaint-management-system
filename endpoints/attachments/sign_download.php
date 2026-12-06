<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AuthMiddleware;
use AmboCMS\Storage\SupabaseStorageClient;
use AmboCMS\Workflow\ComplaintRepository;

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    JsonResponse::error('Method not allowed.', 405);
}

try {
    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    if ($user === null) {
        JsonResponse::error('Authentication required.', 401);
    }

    $attachmentId = trim((string) ($_GET['attachment_id'] ?? ''));
    if ($attachmentId === '') {
        JsonResponse::error('attachment_id is required.', 400);
    }

    $stmt = $pdo->prepare('SELECT * FROM complaint_attachments WHERE id = :aid LIMIT 1');
    $stmt->execute(['aid' => $attachmentId]);
    $att = $stmt->fetch();
    if (!is_array($att)) {
        JsonResponse::error('Attachment not found.', 404);
    }

    $repo = new ComplaintRepository($pdo);
    $complaint = $repo->findById((string) $att['complaint_id']);
    if ($complaint === null) {
        JsonResponse::error('Parent complaint not found.', 404);
    }

    if (!\AmboCMS\Security\AccessPolicy::canView($user, $complaint)) {
        JsonResponse::error('Attachment not found.', 404);
    }

    $storage = new SupabaseStorageClient(new CurlHttpClient());
    $url = $storage->createSignedDownloadUrl((string) $att['storage_path'], 60);

    JsonResponse::send([
        'ok' => true,
        'signed_download_url' => $url,
        'expires_in' => 60,
        'filename' => $att['original_filename'],
    ]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
