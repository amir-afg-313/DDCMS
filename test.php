<?php

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

try {

    $pdo->beginTransaction();

    $registerNo = generateRegisterNo(
        $pdo,
        'outgoing'
    );

    $pdo->rollBack();

    echo "د ثبت ګڼه: " . $registerNo;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    echo "د ثبت ګڼې په جوړولو کې ستونزه رامنځته شوه.";
}