<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AccessPolicy;
use AmboCMS\Storage\SupabaseStorageClient;
use AmboCMS\Workflow\ComplaintRepository;

Endpoint::run('GET', static function ($pdo, $user): array {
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

    $complaint = (new ComplaintRepository($pdo))->findById((string) $att['complaint_id']);
    if ($complaint === null) {
        JsonResponse::error('Parent complaint not found.', 404);
    }
    if (!AccessPolicy::canView($user, $complaint)) {
        JsonResponse::error('Attachment not found.', 404);
    }

    $url = (new SupabaseStorageClient(new CurlHttpClient()))->createSignedDownloadUrl((string) $att['storage_path'], 60);
    return [
        'signed_download_url' => $url,
        'expires_in' => 60,
        'filename' => $att['original_filename'],
    ];
});
