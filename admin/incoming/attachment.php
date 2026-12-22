<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();


// Allow only GET and HEAD requests

if (!in_array(
    $_SERVER['REQUEST_METHOD'],
    ['GET', 'HEAD'],
    true
)) {

    http_response_code(405);

    header('Allow: GET, HEAD');

    exit('Method not allowed.');
}


// Validate attachment ID

$id = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1
        ]
    ]
);

if (!$id) {

    http_response_code(400);

    exit('Invalid attachment ID.');
}


// Retrieve attachment

$stmt = $pdo->prepare("
    SELECT

        da.id,

        da.file_name,

        da.file_path,

        da.mime_type,

        da.file_size

    FROM document_attachments da

    INNER JOIN incoming_letters il
        ON il.id = da.incoming_id

    WHERE da.id = ?

    LIMIT 1
");

$stmt->execute([$id]);

$attachment = $stmt->fetch(PDO::FETCH_ASSOC);


// Check attachment existence

if (!$attachment) {

    http_response_code(404);

    exit('Attachment not found.');
}


// Allowed file types

$allowedTypes = [

    'image/jpeg' => 'jpg',

    'image/png' => 'png',

    'application/pdf' => 'pdf'

];

$mimeType = $attachment['mime_type'];

if (!isset($allowedTypes[$mimeType])) {

    http_response_code(415);

    exit('Unsupported file type.');
}


// Resolve storage directory

$storageRoot = realpath(
    DOCUMENT_STORAGE . '/incoming'
);


// Resolve requested file

$filePath = realpath(
    DOCUMENT_STORAGE
    . '/'
    . $attachment['file_path']
);


// Verify storage paths

if (
    $storageRoot === false ||
    $filePath === false
) {

    http_response_code(404);

    exit('File not found.');
}


// Prevent directory traversal

$allowedRoot =
    $storageRoot . DIRECTORY_SEPARATOR;

if (
    strncmp(
        $filePath,
        $allowedRoot,
        strlen($allowedRoot)
    ) !== 0
) {

    http_response_code(403);

    exit('Access denied.');
}


// Verify file readability

if (
    !is_file($filePath) ||
    !is_readable($filePath)
) {

    http_response_code(404);

    exit('File unavailable.');
}


// Verify actual MIME type

$finfo = new finfo(FILEINFO_MIME_TYPE);

$actualMimeType = $finfo->file($filePath);

if ($actualMimeType !== $mimeType) {

    http_response_code(415);

    exit('Invalid file content.');
}


// Determine response mode

$download = isset($_GET['download'])
    && $_GET['download'] === '1';

$disposition = $download
    ? 'attachment'
    : 'inline';


// Sanitize original filename

$fileName = basename(
    str_replace(
        '\\',
        '/',
        $attachment['file_name']
    )
);

$fileName = str_replace(
    ["\r", "\n", "\0"],
    '',
    $fileName
);

$extension = $allowedTypes[$mimeType];

$fallbackName =
    'incoming_document_'
    . $id
    . '.'
    . $extension;

if ($fileName === '') {

    $fileName = $fallbackName;
}

$encodedName = rawurlencode($fileName);


// Get actual file size

$fileSize = filesize($filePath);

if ($fileSize === false) {

    http_response_code(500);

    exit('Unable to read file.');
}


// Open file before sending response

$fileHandle = fopen($filePath, 'rb');

if ($fileHandle === false) {

    http_response_code(500);

    exit('Unable to open file.');
}


// Release session lock

session_write_close();


// Clear output buffers

while (ob_get_level() > 0) {

    ob_end_clean();
}


// Security headers

header('X-Content-Type-Options: nosniff');

header('X-Frame-Options: SAMEORIGIN');

header('Referrer-Policy: no-referrer');

header(
    'Cache-Control: private, no-store, no-cache, '
    . 'must-revalidate, max-age=0'
);

header('Pragma: no-cache');

header('Expires: 0');


// File response headers

header('Content-Type: ' . $mimeType);

header('Content-Length: ' . $fileSize);

header(
    'Content-Disposition: '
    . $disposition
    . '; filename="' . $fallbackName . '"'
    . "; filename*=UTF-8''" . $encodedName
);


// Send file content

if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {

    fpassthru($fileHandle);
}

fclose($fileHandle);

exit;
