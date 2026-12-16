<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Http\Endpoint;
use AmboCMS\Http\JsonResponse;
use AmboCMS\Security\AccessPolicy;
use AmboCMS\Storage\SupabaseStorageClient;
use AmboCMS\Workflow\ComplaintRepository;

const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'mp3', 'm4a'];
const MAX_UPLOAD_BYTES = 5242880; // 5 MB

Endpoint::run('POST', static function ($pdo, $user): array {
    $body = JsonResponse::readJsonBody();
    $complaintId = trim((string) ($body['complaint_id'] ?? ''));
    $filename = trim((string) ($body['filename'] ?? ''));
    $mimeType = trim((string) ($body['mime_type'] ?? 'application/octet-stream'));
    $sizeBytes = (int) ($body['size_bytes'] ?? 0);

    if ($complaintId === '' || $filename === '' || $sizeBytes <= 0 || $sizeBytes > MAX_UPLOAD_BYTES) {
        JsonResponse::error('Valid complaint_id, filename, and size_bytes (<= 5MB) are required.', 422);
    }
    if (!in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), ALLOWED_EXTENSIONS, true)) {
        JsonResponse::error('Unsupported file type. Allowed: PDF, JPG, PNG, DOCX, MP3, M4A.', 422);
    }

    $target = (new ComplaintRepository($pdo))->findById($complaintId);
    if ($target === null || !AccessPolicy::canView($user, $target)) {
        JsonResponse::error('Complaint not found.', 404);
    }

    $signed = (new SupabaseStorageClient(new CurlHttpClient()))->createSignedUploadUrl($complaintId, $filename);
    $row = SupabaseDb::insert($pdo, 'complaint_attachments', [
        'complaint_id' => $complaintId,
        'uploader_uuid' => $user['id'],
        'uploader_role' => $user['role'],
        'storage_path' => $signed['storage_path'],
        'original_filename' => basename($filename),
        'mime_type' => $mimeType,
        'size_bytes' => $sizeBytes,
    ], 'id');

    return [
        'attachment_id' => $row !== null ? (string) ($row['id'] ?? '') : null,
        'signed_upload_url' => $signed['signed_url'],
        'storage_path' => $signed['storage_path'],
    ];
});
