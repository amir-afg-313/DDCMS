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

function validateAttachments(array $files): array
{
    $validatedFiles = [];

    $allowedTypes = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'application/pdf' => 'pdf'
    ];

    $imageCount = 0;
    $pdfCount = 0;

    if (empty($files['name'])) {
        return [];
    }

    if (count($files['name']) > MAX_ATTACHMENTS) {

        throw new RuntimeException(
            'یوازې یو عکس او یو PDF فایل انتخاب کړئ.'
        );
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);

    foreach ($files['name'] as $index => $name) {

        $error = $files['error'][$index];

        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        if ($error !== UPLOAD_ERR_OK) {

            throw new RuntimeException(
                'د فایل په پورته کولو کې ستونزه رامنځته شوه.'
            );
        }

        $tmpName = $files['tmp_name'][$index];

        if (!is_uploaded_file($tmpName)) {

            throw new RuntimeException(
                'انتخاب شوی فایل ناسم دی.'
            );
        }

        $size = filesize($tmpName);

        $mimeType = $finfo->file($tmpName);

        if (!isset($allowedTypes[$mimeType])) {

            throw new RuntimeException(
                'یوازې JPG، PNG او PDF فایلونه د منلو وړ دي.'
            );
        }

        if ($size === false || $size < 1) {

            throw new RuntimeException(
                'انتخاب شوی فایل تش یا خراب دی.'
            );
        }


        // Image validation

        if (in_array(
            $mimeType,
            ['image/jpeg', 'image/png'],
            true
        )) {

            $imageCount++;

            if ($imageCount > 1) {

                throw new RuntimeException(
                    'یوازې یو عکس انتخاب کړئ.'
                );
            }

            if ($size > MAX_IMAGE_SIZE) {

                throw new RuntimeException(
                    'د عکس حجم باید له ۱۰ مېګابایټ څخه زیات نه وي.'
                );
            }

            if (@getimagesize($tmpName) === false) {

                throw new RuntimeException(
                    'انتخاب شوی عکس ناسم دی.'
                );
            }
        }


        // PDF validation

        if ($mimeType === 'application/pdf') {

            $pdfCount++;

            if ($pdfCount > 1) {

                throw new RuntimeException(
                    'یوازې یو PDF فایل انتخاب کړئ.'
                );
            }

            if ($size > MAX_PDF_SIZE) {

                throw new RuntimeException(
                    'د PDF حجم باید له ۵۰ مېګابایټ څخه زیات نه وي.'
                );
            }

            $signature = file_get_contents(
                $tmpName,
                false,
                null,
                0,
                5
            );

            if ($signature !== '%PDF-') {

                throw new RuntimeException(
                    'انتخاب شوی PDF فایل ناسم دی.'
                );
            }
        }


        // Validated file information

        $validatedFiles[] = [
            'original_name' => basename($name),
            'tmp_name'      => $tmpName,
            'size'          => $size,
            'mime_type'     => $mimeType,
            'extension'     => $allowedTypes[$mimeType]
        ];
    }

    return $validatedFiles;
}

function saveOutgoingAttachments(
    PDO $pdo,
    string $documentId,
    string $recipientId,
    array $files,
    array &$savedPaths
): void {

    $relativeDir = 'outgoing/'
                 . $documentId . '/'
                 . $recipientId;

    $uploadDir = DOCUMENT_STORAGE
               . '/' . $relativeDir;

    if (!is_dir($uploadDir)) {

        if (!mkdir($uploadDir, 0750, true)) {
            throw new RuntimeException(
                'د فایلونو فولډر جوړ نه شو.'
            );
        }
    }

    $stmt = $pdo->prepare("
        INSERT INTO document_attachments (
            outgoing_id,
            outgoing_recipient_id,
            file_name,
            stored_name,
            file_path,
            mime_type,
            file_size,
            page_number
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");

    foreach ($files as $file) {

        $storedName = bin2hex(random_bytes(32))
                    . '.'
                    . $file['extension'];

        $destination = $uploadDir
                     . '/'
                     . $storedName;

        if (!move_uploaded_file(
            $file['tmp_name'],
            $destination
        )) {
            throw new RuntimeException(
                'د مکتوب فایل ثبت نه شو.'
            );
        }

        $savedPaths[] = $destination;

        $stmt->execute([
            $documentId,
            $recipientId,
            $file['original_name'],
            $storedName,
            $relativeDir . '/' . $storedName,
            $file['mime_type'],
            $file['size'],
            $file['mime_type'] === 'application/pdf'
                ? null
                : 1
        ]);
    }
}

function validateRecipientFiles(string $key): array
{
    $files = [
        'name' => [],
        'tmp_name' => [],
        'error' => [],
        'size' => [],
        'type' => []
    ];

    foreach (['recipient_image', 'recipient_pdf'] as $field) {

        $singleFile = [];

        foreach (array_keys($files) as $property) {

            $singleFile[$property] =
                $_FILES[$field][$property][$key]
                ?? ($property === 'error'
                    ? UPLOAD_ERR_NO_FILE
                    : '');
        }

        $validated = validateAttachments([
            'name' => [$singleFile['name']],
            'tmp_name' => [$singleFile['tmp_name']],
            'error' => [$singleFile['error']],
            'size' => [$singleFile['size']],
            'type' => [$singleFile['type']]
        ]);

        foreach ($validated as $file) {

            if (
                $field === 'recipient_image' &&
                !in_array(
                    $file['mime_type'],
                    ['image/jpeg', 'image/png'],
                    true
                )
            ) {
                throw new RuntimeException(
                    'د عکس په برخه کې یوازې عکس انتخاب کړئ.'
                );
            }

            if (
                $field === 'recipient_pdf' &&
                $file['mime_type'] !== 'application/pdf'
            ) {
                throw new RuntimeException(
                    'د PDF په برخه کې یوازې PDF انتخاب کړئ.'
                );
            }

            $result[] = $file;
        }
    }

    return $result ?? [];
}
function validateOutgoingRecipients(
    PDO $pdo,
    array $recipients
): array {

    if (
        count($recipients) < 1 ||
        count($recipients) > MAX_RECIPIENTS 
    ) {
        throw new RuntimeException(
            'د ترلاسه کوونکو ادارو شمېر ناسم دی.'
        );
    }

    $validated = [];

    $usedOrganizations = [];

    $stmt = $pdo->prepare("
        SELECT id
        FROM organizations
        WHERE id = ?
        AND is_active = 1
        AND correspondence_direction IN ('outgoing', 'both')
    ");

    foreach ($recipients as $key => $recipient) {

        if (!is_array($recipient)) {
            throw new RuntimeException(
                'د ادارې معلومات ناسم دي.'
            );
        }

        $organizationId = filter_var(
            $recipient['organization_id'] ?? '',
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        $receiptNo = cleanInput(
            $recipient['receipt_no'] ?? ''
        );

        $recipientName = cleanInput(
            $recipient['recipient_name'] ?? ''
        );

        if (!$organizationId) {
            throw new RuntimeException(
                'ترلاسه کوونکې اداره انتخاب کړئ.'
            );
        }

        if ($receiptNo === '') {
            throw new RuntimeException(
                'د هرې ادارې د رسید ګڼه لازمي ده.'
            );
        }

        if (
            mb_strlen($receiptNo) > 50 ||
            mb_strlen($recipientName) > 200
        ) {
            throw new RuntimeException(
                'د ترلاسه کوونکي معلومات له ټاکلي حد څخه اوږده دي.'
            );
        }

        if (in_array(
            $organizationId,
            $usedOrganizations,
            true
        )) {
            throw new RuntimeException(
                'یوه اداره دوه ځله نه شي انتخابېدای.'
            );
        }

        $stmt->execute([$organizationId]);

        if (!$stmt->fetchColumn()) {
            throw new RuntimeException(
                'انتخاب شوې اداره ناسمه ده.'
            );
        }

        $usedOrganizations[] = $organizationId;

        $validated[] = [
            'organization_id' => $organizationId,
            'receipt_no' => $receiptNo,
            'recipient_name' => $recipientName,
            'files' => validateRecipientFiles((string) $key)
        ];
    }

    return $validated;
}
function saveOutgoingRecipients(
    PDO $pdo,
    string $documentId,
    array $recipients,
    array &$savedPaths
): void {

    $stmt = $pdo->prepare("
        INSERT INTO outgoing_recipients (
            outgoing_id,
            organization_id,
            receipt_no,
            recipient_name
        ) VALUES (?, ?, ?, ?)
    ");

    foreach ($recipients as $recipient) {

        $stmt->execute([
            $documentId,
            $recipient['organization_id'],
            $recipient['receipt_no'],
            $recipient['recipient_name'] === ''
                ? null
                : $recipient['recipient_name']
        ]);

        $recipientId = $pdo->lastInsertId();

        saveOutgoingAttachments(
            $pdo,
            $documentId,
            $recipientId,
            $recipient['files'],
            $savedPaths
        );
    }
}

function updateRecipientAttachments(
    PDO $pdo,
    string $documentId,
    string $recipientId,
    array $files,
    array &$savedPaths,
    array &$oldPaths
): void {

    foreach ($files as $file) {

        $isPdf = $file['mime_type'] === 'application/pdf';

        $condition = $isPdf
            ? "mime_type = 'application/pdf'"
            : "mime_type IN ('image/jpeg', 'image/png')";

        $stmt = $pdo->prepare("
            SELECT id, file_path
            FROM document_attachments
            WHERE outgoing_id = ?
            AND outgoing_recipient_id = ?
            AND $condition
            FOR UPDATE
        ");

        $stmt->execute([
            $documentId,
            $recipientId
        ]);

        $existingFiles = $stmt->fetchAll();

        foreach ($existingFiles as $existing) {

            $oldPaths[] = $existing['file_path'];

            $delete = $pdo->prepare("
                DELETE FROM document_attachments
                WHERE id = ?
            ");

            $delete->execute([
                $existing['id']
            ]);
        }

        saveOutgoingAttachments(
            $pdo,
            $documentId,
            $recipientId,
            [$file],
            $savedPaths
        );
    }
}

function removeReplacedOutgoingFiles(
    PDO $pdo,
    array $paths
): void {

    $root = realpath(
        DOCUMENT_STORAGE . '/outgoing'
    );

    if ($root === false) {
        return;
    }

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM document_attachments
        WHERE file_path = ?
    ");

    foreach (array_unique($paths) as $path) {

        $stmt->execute([$path]);

        if ((int) $stmt->fetchColumn() > 0) {
            continue;
        }

        $absolutePath = realpath(
            DOCUMENT_STORAGE . '/' . $path
        );

        if (
            $absolutePath !== false &&
            strpos(
                $absolutePath,
                $root . DIRECTORY_SEPARATOR
            ) === 0 &&
            is_file($absolutePath)
        ) {

            if (!unlink($absolutePath)) {

                error_log(
                    'Could not remove replaced attachment.'
                );
            }
        }
    }
}

function changeOutgoingArchiveStatus(
    PDO $pdo,
    int $documentId,
    int $adminId,
    bool $archive
): bool {

    try {

        $pdo->beginTransaction();

        // Lock document

        $stmt = $pdo->prepare("
            SELECT id, register_no, deleted_at
            FROM outgoing_letters
            WHERE id = ?
            FOR UPDATE
        ");

        $stmt->execute([$documentId]);

        $letter = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$letter) {

            $pdo->rollBack();

            return false;
        }

        // Prevent repeated operations

        $isArchived = $letter['deleted_at'] !== null;

        if ($isArchived === $archive) {

            $pdo->rollBack();

            return false;
        }

        if ($archive) {

            $stmt = $pdo->prepare("
                UPDATE outgoing_letters
                SET
                    deleted_at = NOW(),
                    deleted_by = ?
                WHERE id = ?
                AND deleted_at IS NULL
            ");

            $stmt->execute([
                $adminId,
                $documentId
            ]);

        } else {

            $stmt = $pdo->prepare("
                UPDATE outgoing_letters
                SET
                    deleted_at = NULL,
                    deleted_by = NULL
                WHERE id = ?
                AND deleted_at IS NOT NULL
            ");

            $stmt->execute([$documentId]);
        }

        // Audit log

        $action = $archive
            ? 'archive'
            : 'restore';

        $stmt = $pdo->prepare("
            INSERT INTO audit_logs (
                user_id,
                action,
                module,
                record_id,
                description,
                ip_address
            )
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $adminId,
            $action,
            'outgoing',
            $documentId,
            'Outgoing letter ' . $action
                . ': ' . $letter['register_no'],
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);

        $pdo->commit();

        return true;

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();
        }

        error_log($e->getMessage());

        return false;
    }
}
function validateIncomingAttachments(): array
{
    $attachments = [];

    $fields = [
        'document_image' => 'image',
        'document_pdf' => 'pdf'
    ];

    foreach ($fields as $field => $type) {

        if (!isset($_FILES[$field])) {
            continue;
        }

        $file = $_FILES[$field];

        if ($file['error'] === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        $normalized = [
            'name' => [$file['name']],
            'type' => [$file['type']],
            'tmp_name' => [$file['tmp_name']],
            'error' => [$file['error']],
            'size' => [$file['size']]
        ];

        $validated = validateAttachments($normalized);

        foreach ($validated as $attachment) {

            $mime = $attachment['mime_type'];

            if (
                $type === 'image' &&
                !in_array(
                    $mime,
                    ['image/jpeg', 'image/png'],
                    true
                )
            ) {
                throw new InvalidArgumentException(
                    'مهرباني وکړئ سم عکس انتخاب کړئ.'
                );
            }

            if (
                $type === 'pdf' &&
                $mime !== 'application/pdf'
            ) {
                throw new InvalidArgumentException(
                    'مهرباني وکړئ سم PDF فایل انتخاب کړئ.'
                );
            }

            $attachments[] = $attachment;
        }
    }

    return $attachments;
}
function saveIncomingAttachments(
    PDO $pdo,
    string $documentId,
    array $files,
    array &$savedPaths
): void {

    if (empty($files)) {
        return;
    }

    $relativeDirectory = 'incoming/' . $documentId;

    $directory = DOCUMENT_STORAGE .
        '/' . $relativeDirectory;

    if (
        !is_dir($directory) &&
        !mkdir($directory, 0750, true) &&
        !is_dir($directory)
    ) {
        throw new RuntimeException(
            'Unable to create attachment directory.'
        );
    }

    $stmt = $pdo->prepare("
        INSERT INTO document_attachments (
            incoming_id,
            file_name,
            stored_name,
            file_path,
            mime_type,
            file_size,
            page_number
        )
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");

    foreach ($files as $file) {

        $storedName = bin2hex(random_bytes(16))
            . '.'
            . $file['extension'];

        $relativePath = $relativeDirectory
            . '/'
            . $storedName;

        $absolutePath = DOCUMENT_STORAGE
            . '/'
            . $relativePath;

        if (!move_uploaded_file(
            $file['tmp_name'],
            $absolutePath
        )) {
            throw new RuntimeException(
                'Unable to save incoming attachment.'
            );
        }

        $savedPaths[] = $absolutePath;

        $stmt->execute([
            $documentId,
            $file['original_name'],
            $storedName,
            $relativePath,
            $file['mime_type'],
            $file['size'],
            $file['mime_type'] === 'application/pdf'
                ? null
                : 1
        ]);
    }
}
// ========================================
// OUTGOING LETTERS MASTER SEARCH
// ========================================

function buildOutgoingMasterSearch(
    string $search,
    array &$conditions,
    array &$params
): void {

    $search = mb_substr(
        trim($search),
        0,
        250,
        'UTF-8'
    );

    if ($search === '') {
        return;
    }

    // Normalize highly secret keyword

    $search = preg_replace(
        '/(?:ډېر|ډیر)\s+محرم/u',
        'highly_secret',
        $search
    );

    $keywords = preg_split(
        '/\s+/u',
        $search,
        -1,
        PREG_SPLIT_NO_EMPTY
    );

    if (!$keywords) {
        return;
    }

    $keywords = array_slice($keywords, 0, 10);

    // Main outgoing letter fields

    $searchColumns = [
        'ol.register_no',
        'ol.outgoing_no',
        'ol.file_no',
        'ol.subject',
        'ol.description',
        'ol.approver_name',
        'ol.letter_date',
        'ol.registration_date',
        'ol.page_count'
    ];

    // Status keywords

    $statusMap = [

        'عاجل' => ['urgency', 'urgent'],
        'urgent' => ['urgency', 'urgent'],

        'عادي' => ['urgency', 'normal'],
        'normal' => ['urgency', 'normal'],

        'محرم' => ['confidentiality', 'secret'],
        'secret' => ['confidentiality', 'secret'],

        'highly_secret' => [
            'confidentiality',
            'highly_secret'
        ]
    ];

    foreach ($keywords as $keyword) {

        $keyword = mb_strtolower(
            $keyword,
            'UTF-8'
        );

        // Search urgency and confidentiality

        if (isset($statusMap[$keyword])) {

            [$column, $value] = $statusMap[$keyword];

            $conditions[] = "ol.$column = ?";

            $params[] = $value;

            continue;
        }

        // Search PDF attachments

        if ($keyword === 'pdf') {

            $conditions[] = "EXISTS (

                SELECT 1

                FROM document_attachments da

                WHERE da.outgoing_id = ol.id

                AND da.mime_type = 'application/pdf'

            )";

            continue;
        }

        // Search image attachments

        if (in_array(
            $keyword,
            ['عکس', 'image', 'jpg', 'png'],
            true
        )) {

            $conditions[] = "EXISTS (

                SELECT 1

                FROM document_attachments da

                WHERE da.outgoing_id = ol.id

                AND da.mime_type IN (
                    'image/jpeg',
                    'image/png'
                )

            )";

            continue;
        }

        // Search main letter fields

        $keywordConditions = [];

        $pattern = '%' . $keyword . '%';

        foreach ($searchColumns as $column) {

            $keywordConditions[] = "$column LIKE ?";

            $params[] = $pattern;
        }

        // Search recipient organizations,
        // receipt numbers and recipient names

        $keywordConditions[] = "EXISTS (

            SELECT 1

            FROM outgoing_recipients r

            LEFT JOIN organizations o
                ON o.id = r.organization_id

            WHERE r.outgoing_id = ol.id

            AND (

                r.receipt_no LIKE ?

                OR r.recipient_name LIKE ?

                OR o.organization_name LIKE ?

            )

        )";

        $params[] = $pattern;
        $params[] = $pattern;
        $params[] = $pattern;

        // Search attachment filenames

        $keywordConditions[] = "EXISTS (

            SELECT 1

            FROM document_attachments da

            WHERE da.outgoing_id = ol.id

            AND da.file_name LIKE ?

        )";

        $params[] = $pattern;

        // Search registrar name

        $keywordConditions[] = "EXISTS (

            SELECT 1

            FROM users u

            WHERE u.id = ol.created_by

            AND u.full_name LIKE ?

        )";

        $params[] = $pattern;

        // Combine all fields for this keyword

        $conditions[] = '(' .

            implode(' OR ', $keywordConditions) .

        ')';
    }
}

// ========================================
// UPDATE INCOMING ATTACHMENTS
// ========================================

function updateIncomingAttachments(
    PDO $pdo,
    string $documentId,
    array $files,
    array &$savedPaths,
    array &$oldPaths
): void {

    if (empty($files)) {
        return;
    }

    foreach ($files as $file) {

        $isPdf =
            $file['mime_type'] === 'application/pdf';

        if ($isPdf) {

            $typeCondition =
                "mime_type = 'application/pdf'";

        } else {

            $typeCondition =
                "mime_type IN ('image/jpeg', 'image/png')";
        }


        // Find existing attachments of the same type

        $stmt = $pdo->prepare("
            SELECT id, file_path

            FROM document_attachments

            WHERE incoming_id = ?

            AND $typeCondition

            FOR UPDATE
        ");

        $stmt->execute([$documentId]);

        $existingFiles =
            $stmt->fetchAll(PDO::FETCH_ASSOC);


        // Remove old attachment database records

        $deleteStmt = $pdo->prepare("
            DELETE FROM document_attachments

            WHERE id = ?

            AND incoming_id = ?
        ");

        foreach ($existingFiles as $existing) {

            $oldPaths[] = $existing['file_path'];

            $deleteStmt->execute([
                $existing['id'],
                $documentId
            ]);
        }


        // Save the new attachment

        saveIncomingAttachments(
            $pdo,
            $documentId,
            [$file],
            $savedPaths
        );
    }
}

// ========================================
// CLEAN UP REPLACED INCOMING FILES
// ========================================

function removeReplacedIncomingFiles(
    PDO $pdo,
    array $oldPaths
): void {

    $storageRoot = realpath(
        DOCUMENT_STORAGE . '/incoming'
    );

    if ($storageRoot === false) {
        return;
    }

    $allowedRoot =
        $storageRoot . DIRECTORY_SEPARATOR;

    $stmt = $pdo->prepare("
        SELECT COUNT(*)

        FROM document_attachments

        WHERE file_path = ?
    ");

    foreach (array_unique($oldPaths) as $relativePath) {

        try {

            // Ensure no attachment still uses this file

            $stmt->execute([$relativePath]);

            if ((int) $stmt->fetchColumn() > 0) {
                continue;
            }


            $absolutePath = realpath(
                DOCUMENT_STORAGE . '/' . $relativePath
            );

            if ($absolutePath === false) {
                continue;
            }


            // Verify safe storage location

            if (
                strncmp(
                    $absolutePath,
                    $allowedRoot,
                    strlen($allowedRoot)
                ) !== 0
            ) {
                continue;
            }


            // Remove old physical file

            if (is_file($absolutePath)) {

                if (!unlink($absolutePath)) {

                    error_log(
                        'Unable to remove replaced incoming file.'
                    );
                }
            }

        } catch (Throwable $e) {

            error_log(
                'Incoming attachment cleanup: '
                . $e->getMessage()
            );
        }
    }
}

// ========================================
// INCOMING ARCHIVE AND RESTORE
// ========================================

function changeIncomingArchiveStatus(
    PDO $pdo,
    int $documentId,
    int $adminId,
    bool $archive
): bool {

    try {

        $pdo->beginTransaction();


        // Lock the incoming letter

        $stmt = $pdo->prepare("
            SELECT
                id,
                register_no,
                deleted_at

            FROM incoming_letters

            WHERE id = ?

            FOR UPDATE
        ");

        $stmt->execute([$documentId]);

        $letter = $stmt->fetch(PDO::FETCH_ASSOC);


        // Verify document exists

        if (!$letter) {

            $pdo->rollBack();

            return false;
        }


        $isArchived =
            $letter['deleted_at'] !== null;


        // Prevent duplicate operations

        if ($isArchived === $archive) {

            $pdo->rollBack();

            return false;
        }


        // Archive document

        if ($archive) {

            $stmt = $pdo->prepare("
                UPDATE incoming_letters

                SET

                    deleted_at = NOW(),

                    deleted_by = ?

                WHERE id = ?

                AND deleted_at IS NULL
            ");

            $stmt->execute([
                $adminId,
                $documentId
            ]);

            $action = 'archive';

        } else {

            // Restore document

            $stmt = $pdo->prepare("
                UPDATE incoming_letters

                SET

                    deleted_at = NULL,

                    deleted_by = NULL

                WHERE id = ?

                AND deleted_at IS NOT NULL
            ");

            $stmt->execute([$documentId]);

            $action = 'restore';
        }


        if ($stmt->rowCount() !== 1) {

            throw new RuntimeException(
                'Archive status was not changed.'
            );
        }


        // Record audit log

        $stmt = $pdo->prepare("
            INSERT INTO audit_logs (

                user_id,

                action,

                module,

                record_id,

                description,

                ip_address

            )

            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([

            $adminId,

            $action,

            'incoming',

            $documentId,

            'Incoming letter '
                . $action
                . ': '
                . $letter['register_no'],

            $_SERVER['REMOTE_ADDR'] ?? null

        ]);


        $pdo->commit();

        return true;

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();
        }

        error_log(
            'Incoming archive error: '
            . $e->getMessage()
        );

        return false;
    }
}

// ========================================
// INCOMING MASTER SEARCH
// ========================================

function buildIncomingMasterSearch(
    string $search,
    array &$conditions,
    array &$params
): void {

    $search = mb_substr(
        trim($search),
        0,
        250,
        'UTF-8'
    );

    if ($search === '') {
        return;
    }


    // Normalize highly secret status

    $search = preg_replace(
        '/(?:ډېر|ډیر)\s+محرم/u',
        'highly_secret',
        $search
    );


    // Split search into keywords

    $keywords = preg_split(
        '/\s+/u',
        $search,
        -1,
        PREG_SPLIT_NO_EMPTY
    );

    if (!$keywords) {
        return;
    }

    $keywords = array_slice(
        $keywords,
        0,
        10
    );


    // Searchable fields

    $searchColumns = [

        'il.register_no',

        'il.original_outgoing_no',

        'il.original_receipt_no',

        'il.file_no',

        'il.subject',

        'il.sender_name',

        'il.description',

        'il.approver_name',

        'il.letter_date',

        'il.received_date',

        'il.registration_date',

        'il.page_count',

        'il.deleted_at',

        'o.organization_name'

    ];


    // Status mapping

    $statusMap = [

        'عاجل' => ['urgency', 'urgent'],

        'urgent' => ['urgency', 'urgent'],

        'عادي' => ['urgency', 'normal'],

        'normal' => ['urgency', 'normal'],

        'محرم' => ['confidentiality', 'secret'],

        'secret' => ['confidentiality', 'secret'],

        'highly_secret' => [
            'confidentiality',
            'highly_secret'
        ]

    ];


    foreach ($keywords as $keyword) {

        $keyword = mb_strtolower(
            $keyword,
            'UTF-8'
        );


        // Status search

        if (isset($statusMap[$keyword])) {

            [$column, $value] =
                $statusMap[$keyword];

            $conditions[] = "il.$column = ?";

            $params[] = $value;

            continue;
        }


        // PDF search

        if ($keyword === 'pdf') {

            $conditions[] = "EXISTS (

                SELECT 1

                FROM document_attachments da

                WHERE da.incoming_id = il.id

                AND da.mime_type = 'application/pdf'

            )";

            continue;
        }


        // Image search

        if (in_array(

            $keyword,

            ['عکس', 'image', 'jpg', 'png'],

            true

        )) {

            $conditions[] = "EXISTS (

                SELECT 1

                FROM document_attachments da

                WHERE da.incoming_id = il.id

                AND da.mime_type IN (
                    'image/jpeg',
                    'image/png'
                )

            )";

            continue;
        }


        // Search normal document fields

        $keywordConditions = [];

        $pattern = '%' . $keyword . '%';

        foreach ($searchColumns as $column) {

            $keywordConditions[] =
                "$column LIKE ?";

            $params[] = $pattern;
        }


        // Search attachment filenames

        $keywordConditions[] = "EXISTS (

            SELECT 1

            FROM document_attachments da

            WHERE da.incoming_id = il.id

            AND da.file_name LIKE ?

        )";

        $params[] = $pattern;


        // Search registrar name

        $keywordConditions[] = "EXISTS (

            SELECT 1

            FROM users u

            WHERE u.id = il.created_by

            AND u.full_name LIKE ?

        )";

        $params[] = $pattern;


        // Search archiving administrator

        $keywordConditions[] = "EXISTS (

            SELECT 1

            FROM users au

            WHERE au.id = il.deleted_by

            AND au.full_name LIKE ?

        )";

        $params[] = $pattern;


        // Combine keyword conditions

        $conditions[] = '('

            . implode(
                ' OR ',
                $keywordConditions
            )

            . ')';
    }
}
function validateDecisionAttachments(): array
{
    $validatedFiles = [];

    $fields = [
        'decision_image' => 'image',
        'decision_pdf'   => 'pdf'
    ];

    foreach ($fields as $field => $type) {

        if (
            !isset($_FILES[$field]) ||
            $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE
        ) {
            continue;
        }

        $file = $_FILES[$field];

        $normalized = [
            'name'     => [$file['name']],
            'type'     => [$file['type']],
            'tmp_name' => [$file['tmp_name']],
            'error'    => [$file['error']],
            'size'     => [$file['size']]
        ];

        $files = validateAttachments($normalized);

        foreach ($files as $validatedFile) {

            $mime = $validatedFile['mime_type'];

            if (
                $type === 'image' &&
                !in_array($mime, ['image/jpeg', 'image/png'], true)
            ) {
                throw new RuntimeException(
                    'یوازې JPG او PNG عکسونه منل کېږي.'
                );
            }

            if (
                $type === 'pdf' &&
                $mime !== 'application/pdf'
            ) {
                throw new RuntimeException(
                    'یوازې PDF فایل منل کېږي.'
                );
            }

            $validatedFiles[] = $validatedFile;
        }
    }

    return $validatedFiles;
}
function saveDecisionAttachments(
    PDO $pdo,
    string $decisionId,
    array $files,
    array &$savedPaths
): void {

    if (empty($files)) {
        return;
    }

    $relativeDirectory = 'decisions/' . $decisionId;

    $directory = DOCUMENT_STORAGE . '/' . $relativeDirectory;

    if (!is_dir($directory)) {

        if (
            !mkdir($directory, 0750, true) &&
            !is_dir($directory)
        ) {
            throw new RuntimeException(
                'د فایلونو فولډر جوړ نه شو.'
            );
        }
    }

    $stmt = $pdo->prepare("
        INSERT INTO document_attachments (
            decision_id,
            file_name,
            stored_name,
            file_path,
            mime_type,
            file_size,
            page_number
        ) VALUES (?, ?, ?, ?, ?, ?, ?)
    ");

    foreach ($files as $file) {

        $storedName = bin2hex(random_bytes(16))
            . '.'
            . $file['extension'];

        $relativePath = $relativeDirectory
            . '/'
            . $storedName;

        $absolutePath = DOCUMENT_STORAGE
            . '/'
            . $relativePath;

        if (!move_uploaded_file(
            $file['tmp_name'],
            $absolutePath
        )) {
            throw new RuntimeException(
                'د فایل ذخیره کولو پر مهال ستونزه رامنځته شوه.'
            );
        }

        $savedPaths[] = $absolutePath;

        $pageNumber = $file['mime_type'] === 'application/pdf'
            ? null
            : 1;

        $stmt->execute([
            $decisionId,
            $file['original_name'],
            $storedName,
            $relativePath,
            $file['mime_type'],
            $file['size'],
            $pageNumber
        ]);
    }
}
function buildDecisionMasterSearch(
    string $search,
    array &$conditions,
    array &$params
): void {

    $search = mb_substr(trim($search), 0, 250);

    if ($search === '') {
        return;
    }

    $tokens = preg_split(
        '/\s+/u',
        $search,
        -1,
        PREG_SPLIT_NO_EMPTY
    );

    $tokens = array_slice($tokens ?: [], 0, 10);

    $columns = [
        'dl.register_no',
        'dl.file_no',
        'dl.decision_date',
        'dl.decision_maker',
        'dl.summary',
        'dl.first_party_name',
        'dl.first_party_father_name',
        'dl.first_party_province',
        'dl.first_party_district',
        'dl.second_party_name',
        'dl.second_party_father_name',
        'dl.second_party_province',
        'dl.second_party_district',
        'dl.created_at'
    ];

    foreach ($tokens as $token) {

        $keyword = mb_strtolower($token);

        // Search PDF attachments

        if ($keyword === 'pdf') {

            $conditions[] = "
                EXISTS (
                    SELECT 1
                    FROM document_attachments da
                    WHERE da.decision_id = dl.id
                    AND da.mime_type = 'application/pdf'
                )
            ";

            continue;
        }

        // Search image attachments

        if (in_array(
            $keyword,
            ['عکس', 'image', 'jpg', 'png'],
            true
        )) {

            $conditions[] = "
                EXISTS (
                    SELECT 1
                    FROM document_attachments da
                    WHERE da.decision_id = dl.id
                    AND da.mime_type IN (
                        'image/jpeg',
                        'image/png'
                    )
                )
            ";

            continue;
        }

        $parts = [];

        $value = '%' . strtr($token, [
            '!' => '!!',
            '%' => '!%',
            '_' => '!_'
        ]) . '%';

        foreach ($columns as $column) {

            $parts[] = "$column LIKE ? ESCAPE '!'";

            $params[] = $value;
        }

        // Search registrar

        $parts[] = "
            EXISTS (
                SELECT 1
                FROM users u
                WHERE u.id = dl.created_by
                AND u.full_name LIKE ? ESCAPE '!'
            )
        ";

        $params[] = $value;

        // Search attachment filenames

        $parts[] = "
            EXISTS (
                SELECT 1
                FROM document_attachments da
                WHERE da.decision_id = dl.id
                AND da.file_name LIKE ? ESCAPE '!'
            )
        ";

        $params[] = $value;

        $conditions[] = '(' . implode(' OR ', $parts) . ')';
    }
}
function updateDecisionAttachments(
    PDO $pdo,
    string $decisionId,
    array $files,
    array &$savedPaths,
    array &$oldPaths
): void {

    foreach ($files as $file) {

        $isPdf = $file['mime_type'] === 'application/pdf';

        $typeCondition = $isPdf
            ? "mime_type = 'application/pdf'"
            : "mime_type IN ('image/jpeg', 'image/png')";

        // Find existing attachments of the same type

        $stmt = $pdo->prepare("
            SELECT id, file_path
            FROM document_attachments
            WHERE decision_id = ?
            AND $typeCondition
            FOR UPDATE
        ");

        $stmt->execute([$decisionId]);

        $oldFiles = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Remove old database records

        foreach ($oldFiles as $oldFile) {

            $deleteStmt = $pdo->prepare("
                DELETE FROM document_attachments
                WHERE id = ?
                AND decision_id = ?
            ");

            $deleteStmt->execute([
                $oldFile['id'],
                $decisionId
            ]);

            $oldPaths[] = $oldFile['file_path'];
        }

        // Save the new attachment

        saveDecisionAttachments(
            $pdo,
            $decisionId,
            [$file],
            $savedPaths
        );
    }
}
function removeReplacedDecisionFiles(
    PDO $pdo,
    array $oldPaths
): void {

    $root = realpath(
        DOCUMENT_STORAGE . '/decisions'
    );

    if ($root === false) {
        return;
    }

    foreach (array_unique($oldPaths) as $relativePath) {

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM document_attachments
            WHERE file_path = ?
        ");

        $stmt->execute([$relativePath]);

        if ((int) $stmt->fetchColumn() > 0) {
            continue;
        }

        $absolutePath = realpath(
            DOCUMENT_STORAGE . '/' . $relativePath
        );

        if (
            $absolutePath !== false
            &&
            str_starts_with(
                $absolutePath,
                $root . DIRECTORY_SEPARATOR
            )
            &&
            is_file($absolutePath)
        ) {

            if (!unlink($absolutePath)) {

                error_log(
                    'Failed to remove replaced decision attachment.'
                );
            }
        }
    }
}