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
use AmboCMS\Workflow\ComplaintStateMachine;

const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'mp3', 'm4a'];
const MAX_UPLOAD_BYTES = 5242880; // 5 MB
const ALLOWED_MIME_BY_EXTENSION = [
    'pdf' => ['application/pdf', 'application/octet-stream'],
    'jpg' => ['image/jpeg', 'image/pjpeg', 'application/octet-stream'],
    'jpeg' => ['image/jpeg', 'image/pjpeg', 'application/octet-stream'],
    'png' => ['image/png', 'application/octet-stream'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
    'mp3' => ['audio/mpeg', 'audio/mp3', 'application/octet-stream'],
    'm4a' => ['audio/mp4', 'audio/x-m4a', 'audio/m4a', 'video/mp4', 'application/octet-stream'],
];

Endpoint::run('POST', static function ($pdo, $user): array {
    $body = JsonResponse::readJsonBody();
    $complaintId = ComplaintStateMachine::normalizeReference((string) ($body['complaint_id'] ?? ''));
    $rawFilename = trim((string) ($body['filename'] ?? ''));
    $filename = basename($rawFilename);
    $rawMime = trim((string) ($body['mime_type'] ?? 'application/octet-stream'));
    $mimeType = strtolower(trim(explode(';', $rawMime)[0] ?? ''));
    $sizeBytes = (int) ($body['size_bytes'] ?? 0);

    if ($complaintId === '' || $rawFilename === '' || $filename === '' || $filename !== $rawFilename
        || $filename === '.' || $filename === '..' || mb_strlen($filename) > 255
        || $sizeBytes <= 0 || $sizeBytes > MAX_UPLOAD_BYTES) {
        JsonResponse::error('Valid complaint_id, filename (<= 255 chars), and size_bytes (<= 5MB) are required.', 422);
    }
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_EXTENSIONS, true)) {
        JsonResponse::error('Unsupported file type. Allowed: PDF, JPG, PNG, DOCX, MP3, M4A.', 422);
    }
    if ($mimeType === '') {
        $mimeType = 'application/octet-stream';
    }
    if (!in_array($mimeType, ALLOWED_MIME_BY_EXTENSION[$ext] ?? [], true)) {
        JsonResponse::error('File MIME type does not match the file extension.', 422);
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
        'original_filename' => $filename,
        'mime_type' => $mimeType,
        'size_bytes' => $sizeBytes,
    ], 'id');

    return [
        'attachment_id' => $row !== null ? (string) ($row['id'] ?? '') : null,
        'signed_upload_url' => $signed['signed_url'],
        'storage_path' => $signed['storage_path'],
    ];
});
