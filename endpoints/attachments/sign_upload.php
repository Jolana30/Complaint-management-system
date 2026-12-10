<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AuthMiddleware;
use AmboCMS\Storage\SupabaseStorageClient;
use AmboCMS\Workflow\ComplaintRepository;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    JsonResponse::error('Method not allowed.', 405);
}

const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'mp3', 'm4a'];
const MAX_UPLOAD_BYTES = 5242880; // 5 MB

try {
    $pdo = SupabaseDb::connection();
    $user = AuthMiddleware::authenticate($pdo);
    if ($user === null) {
        JsonResponse::error('Authentication required.', 401);
    }

    $body = JsonResponse::readJsonBody();
    $complaintId = trim((string) ($body['complaint_id'] ?? ''));
    $filename = trim((string) ($body['filename'] ?? ''));
    $mimeType = trim((string) ($body['mime_type'] ?? 'application/octet-stream'));
    $sizeBytes = (int) ($body['size_bytes'] ?? 0);

    if ($complaintId === '' || $filename === '' || $sizeBytes <= 0 || $sizeBytes > MAX_UPLOAD_BYTES) {
        JsonResponse::error('Valid complaint_id, filename, and size_bytes (<= 5MB) are required.', 422);
    }

    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_EXTENSIONS, true)) {
        JsonResponse::error('Unsupported file type. Allowed: PDF, JPG, PNG, DOCX, MP3, M4A.', 422);
    }

    $repo = new ComplaintRepository($pdo);
    $target = $repo->findById($complaintId);
    if ($target === null || !\AmboCMS\Security\AccessPolicy::canView($user, $target)) {
        JsonResponse::error('Complaint not found.', 404);
    }

    $storage = new SupabaseStorageClient(new CurlHttpClient());
    $signed = $storage->createSignedUploadUrl($complaintId, $filename);

    $stmt = $pdo->prepare(
        'INSERT INTO complaint_attachments (complaint_id, uploader_uuid, uploader_role, storage_path, original_filename, mime_type, size_bytes)
         VALUES (:cid, :uid, :role, :path, :fname, :mime, :sz)
         RETURNING id'
    );
    $stmt->execute([
        'cid' => $complaintId,
        'uid' => $user['id'],
        'role' => $user['role'],
        'path' => $signed['storage_path'],
        'fname' => basename($filename),
        'mime' => $mimeType,
        'sz' => $sizeBytes,
    ]);
    $insertedRow = $stmt->fetch();

    JsonResponse::send([
        'ok' => true,
        'attachment_id' => is_array($insertedRow) ? (string) ($insertedRow['id'] ?? '') : null,
        'signed_upload_url' => $signed['signed_url'],
        'storage_path' => $signed['storage_path'],
    ]);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
