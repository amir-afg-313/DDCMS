<?php

function generateRegisterNo(PDO $pdo, string $documentType): string
{
    if (!$pdo->inTransaction()) {
        throw new RuntimeException(
            'Database transaction is required.'
        );
    }

    // Get and lock the current number
    $stmt = $pdo->prepare("
        SELECT last_number
        FROM document_sequences
        WHERE document_type = ?
        FOR UPDATE
    ");

    $stmt->execute([$documentType]);

    $sequence = $stmt->fetch();

    if (!$sequence) {
        throw new RuntimeException(
            'Document type not found.'
        );
    }

    // Generate the next number
    $nextNumber = (int) $sequence['last_number'] + 1;

    // Update the sequence
    $stmt = $pdo->prepare("
        UPDATE document_sequences
        SET last_number = ?
        WHERE document_type = ?
    ");

    $stmt->execute([
        $nextNumber,
        $documentType
    ]);

    // Format registration number
    return str_pad(
        (string) $nextNumber,
        6,
        '0',
        STR_PAD_LEFT
    );
}

//tocans
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}


function verifyCsrfToken($token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}


function cleanInput($value): string
{
    return is_string($value) ? trim($value) : '';
}