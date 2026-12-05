<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/app.php';

requireLogin();

// Validate attachment ID

$id = filter_var(
    $_GET['id'] ?? '',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$id) {

    http_response_code(400);
    exit('د فایل ګڼه ناسمه ده.');
}

// Get attachment from database

$stmt = $pdo->prepare("
    SELECT
        da.id,
        da.file_name,
        da.file_path,
        da.mime_type,
        da.file_size

    FROM document_attachments da

    INNER JOIN outgoing_letters ol
        ON ol.id = da.outgoing_id

    WHERE da.id = ?
    AND ol.deleted_at IS NULL

    LIMIT 1
");

$stmt->execute([$id]);

$file = $stmt->fetch();

if (!$file) {

    http_response_code(404);
    exit('فایل پیدا نه شو.');
}

// Allowed MIME types

$allowedTypes = [
    'image/jpeg',
    'image/png',
    'application/pdf'
];

if (!in_array(
    $file['mime_type'],
    $allowedTypes,
    true
)) {

    http_response_code(403);
    exit('د فایل ډول اجازه نه لري.');
}

// Secure file path

$storageRoot = realpath(
    DOCUMENT_STORAGE . '/outgoing'
);

$filePath = realpath(
    DOCUMENT_STORAGE . '/' . $file['file_path']
);

// Prevent path traversal

if (
    $storageRoot === false ||
    $filePath === false ||
    strpos(
        $filePath,
        $storageRoot . DIRECTORY_SEPARATOR
    ) !== 0 ||
    !is_file($filePath) ||
    !is_readable($filePath)
) {

    http_response_code(404);
    exit('اصلي فایل پیدا نه شو.');
}

// Verify actual file type

$finfo = new finfo(FILEINFO_MIME_TYPE);

$actualMime = $finfo->file($filePath);

if ($actualMime !== $file['mime_type']) {

    http_response_code(403);
    exit('د فایل ډول ناسم دی.');
}

// Inline or download

$download = ($_GET['download'] ?? '') === '1';

$disposition = $download
    ? 'attachment'
    : 'inline';

// Safe filename

$fileName = basename(
    str_replace('\\', '/', $file['file_name'])
);

$fileName = str_replace(
    ["\r", "\n", "\0"],
    '',
    $fileName
);

$encodedName = rawurlencode($fileName);

$extensions = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'application/pdf' => 'pdf'
];

$fallbackName = 'document.'
    . $extensions[$actualMime];

// Close session lock

if (session_status() === PHP_SESSION_ACTIVE) {

    session_write_close();
}

// Clear output buffer

while (ob_get_level() > 0) {

    ob_end_clean();
}

// Security headers

header('X-Content-Type-Options: nosniff');

header('X-Frame-Options: SAMEORIGIN');

header('Referrer-Policy: no-referrer');

header(
    'Cache-Control: private, no-store, no-cache, must-revalidate'
);

header('Pragma: no-cache');

header('Expires: 0');

header('Content-Type: ' . $actualMime);

header('Content-Length: ' . filesize($filePath));

header(
    'Content-Disposition: '
    . $disposition
    . '; filename="' . $fallbackName . '"'
    . "; filename*=UTF-8''"
    . $encodedName
);

// Output file

readfile($filePath);

exit;