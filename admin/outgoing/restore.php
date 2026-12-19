<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    header('Allow: POST');

    exit('ناسمه غوښتنه.');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {

    http_response_code(403);

    exit('امنیتي ټوکن ناسم دی.');
}

$id = filter_var(
    $_POST['id'] ?? '',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$id) {

    http_response_code(400);

    exit('د مکتوب ګڼه ناسمه ده.');
}

$result = changeOutgoingArchiveStatus(
    $pdo,
    $id,
    (int) $_SESSION['admin_id'],
    false
);

if ($result) {

    $_SESSION['success'] =
        'مکتوب په بریالیتوب سره بېرته فعال شو.';

} else {

    $_SESSION['error'] =
        'مکتوب بېرته فعال نه شو.';

}

header(
    'Location: ' . BASE_URL
    . '/admin/outgoing/archived.php'
);

exit;