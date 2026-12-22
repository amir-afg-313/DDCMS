<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();


// Accept POST requests only

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    header('Allow: POST');

    exit('Method not allowed.');
}


// Validate CSRF token

$token = $_POST['csrf_token'] ?? '';

if (
    !is_string($token) ||
    !verifyCsrfToken($token)
) {

    http_response_code(403);

    exit('Invalid CSRF token.');
}


// Validate document ID

$id = filter_input(

    INPUT_POST,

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

    exit('Invalid document ID.');
}


// Archive document

$result = changeIncomingArchiveStatus(

    $pdo,

    $id,

    (int) $_SESSION['admin_id'],

    true

);


// Flash message

if ($result) {

    $_SESSION['incoming_success'] =
        'مکتوب په بریالیتوب سره ارشیف شو.';

} else {

    $_SESSION['incoming_error'] =
        'د مکتوب ارشیف کولو پر مهال ستونزه رامنځته شوه.';
}


// Redirect

header(
    'Location: '
    . BASE_URL
    . '/admin/incoming/index.php'
);

exit;