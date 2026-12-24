
<?php

require_once '../../config/database.php';
require_once '../../includes/auth.php';
require_once '../../config/app.php';

requireLogin();


/* =====================================
   ALLOWED REQUEST METHODS
===================================== */

$method = $_SERVER['REQUEST_METHOD'];

if (!in_array($method, ['GET', 'HEAD'], true)) {

    http_response_code(405);

    header('Allow: GET, HEAD');

    exit;
}


/* =====================================
   VALIDATE ATTACHMENT ID
===================================== */

$id = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$id) {

    http_response_code(400);

    exit('د فایل ګڼه ناسمه ده.');
}


/* =====================================
   FETCH ATTACHMENT
===================================== */

$stmt = $pdo->prepare("
    SELECT

        da.id,
        da.file_name,
        da.file_path,
        da.mime_type,
        da.file_size

    FROM document_attachments da

    INNER JOIN decision_letters dl
        ON dl.id = da.decision_id

    WHERE da.id = ?

    LIMIT 1
");

$stmt->execute([$id]);

$file = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$file) {

    http_response_code(404);

    exit('فایل پیدا نه شو.');
}


/* =====================================
   ALLOWED FILE TYPES
===================================== */

$allowedTypes = [

    'image/jpeg' => 'jpg',

    'image/png' => 'png',

    'application/pdf' => 'pdf'

];

$mimeType = $file['mime_type'];

if (!isset($allowedTypes[$mimeType])) {

    http_response_code(403);

    exit('د فایل ډول د منلو وړ نه دی.');
}


/* =====================================
   SECURE FILE PATH
===================================== */

$storageRoot = realpath(
    DOCUMENT_STORAGE . '/decisions'
);

$absolutePath = realpath(
    DOCUMENT_STORAGE . '/' . $file['file_path']
);

if (
    $storageRoot === false
    ||
    $absolutePath === false
    ||
    !str_starts_with(
        $absolutePath,
        $storageRoot . DIRECTORY_SEPARATOR
    )
    ||
    !is_file($absolutePath)
    ||
    !is_readable($absolutePath)
) {

    http_response_code(404);

    exit('فایل په ذخیره کې پیدا نه شو.');
}


/* =====================================
   VERIFY REAL MIME TYPE
===================================== */

$finfo = new finfo(FILEINFO_MIME_TYPE);

$actualMimeType = $finfo->file($absolutePath);

if ($actualMimeType !== $mimeType) {

    http_response_code(403);

    exit('د فایل اصلي ډول ناسم دی.');
}


/* =====================================
   SAFE DOWNLOAD FILENAME
===================================== */

$originalName = basename(
    str_replace('\\', '/', $file['file_name'])
);

$originalName = preg_replace(
    '/[\x00-\x1F\x7F]/',
    '',
    $originalName
);

$extension = $allowedTypes[$mimeType];

if ($originalName === '') {

    $originalName = 'decision-document.' . $extension;
}

$fallbackName = 'decision-' . $id . '.' . $extension;

$encodedName = rawurlencode($originalName);


/* =====================================
   VIEW OR DOWNLOAD
===================================== */

$isDownload = isset($_GET['download'])
    && $_GET['download'] === '1';

$disposition = $isDownload
    ? 'attachment'
    : 'inline';


/* =====================================
   OPEN FILE
===================================== */

$fileSize = filesize($absolutePath);

$handle = fopen($absolutePath, 'rb');

if ($fileSize === false || $handle === false) {

    if (is_resource($handle)) {
        fclose($handle);
    }

    http_response_code(500);

    exit('د فایل په خلاصولو کې ستونزه رامنځته شوه.');
}


/* =====================================
   RELEASE SESSION LOCK
===================================== */

if (session_status() === PHP_SESSION_ACTIVE) {

    session_write_close();
}


/* =====================================
   CLEAR OUTPUT BUFFER
===================================== */

while (ob_get_level() > 0) {

    ob_end_clean();
}


/* =====================================
   SECURITY HEADERS
===================================== */

header('X-Content-Type-Options: nosniff');

header('X-Frame-Options: SAMEORIGIN');

header('Referrer-Policy: no-referrer');

header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');

header('Pragma: no-cache');

header('Expires: 0');

header('Content-Type: ' . $mimeType);

header('Content-Length: ' . $fileSize);

header(
    "Content-Disposition: $disposition; " .
    "filename=\"$fallbackName\"; " .
    "filename*=UTF-8''$encodedName"
);


/* =====================================
   STREAM FILE
===================================== */

if ($method !== 'HEAD') {

    fpassthru($handle);
}

fclose($handle);

exit;
