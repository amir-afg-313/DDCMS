<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();

$page_title = 'د وارده مکتوب سمون';

$errors = [];

$success = '';

$adminId = (int) $_SESSION['admin_id'];


// ========================================
// HELPER FUNCTIONS
// ========================================

function incomingEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}


function incomingValidDate(string $date): bool
{
    $parsed = DateTime::createFromFormat(
        '!Y-m-d',
        $date
    );

    return $parsed &&
        $parsed->format('Y-m-d') === $date;
}


function incomingNullable(string $value): ?string
{
    return $value === '' ? null : $value;
}


// ========================================
// VALIDATE DOCUMENT ID
// ========================================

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

    header('Location: index.php');

    exit;
}


// ========================================
// LOAD EXISTING LETTER
// ========================================

$stmt = $pdo->prepare("
    SELECT

        il.*,

        u.full_name AS registrar_name

    FROM incoming_letters il

    LEFT JOIN users u
        ON u.id = il.created_by

    WHERE il.id = ?

    LIMIT 1
");

$stmt->execute([$id]);

$letter = $stmt->fetch(PDO::FETCH_ASSOC);


if (!$letter) {

    http_response_code(404);

    exit('مکتوب پیدا نه شو.');
}


// Prevent editing archived documents

if ($letter['deleted_at'] !== null) {

    $_SESSION['incoming_error'] =
        'ارشیف شوی مکتوب د سمون وړ نه دی.';

    header('Location: index.php');

    exit;
}


// ========================================
// LOAD SENDING ORGANIZATIONS
// ========================================

$stmt = $pdo->prepare("
    SELECT id, organization_name

    FROM organizations

    WHERE (

        is_active = 1

        AND correspondence_direction IN (
            'incoming',
            'both'
        )

    )

    OR id = ?

    ORDER BY organization_name ASC
");

$stmt->execute([
    $letter['organization_id']
]);

$organizations =
    $stmt->fetchAll(PDO::FETCH_ASSOC);


// ========================================
// LOAD EXISTING ATTACHMENTS
// ========================================

$stmt = $pdo->prepare("
    SELECT

        id,

        file_name,

        mime_type,

        file_size

    FROM document_attachments

    WHERE incoming_id = ?

    ORDER BY id DESC
");

$stmt->execute([$id]);

$attachments =
    $stmt->fetchAll(PDO::FETCH_ASSOC);


$existingImage = null;

$existingPdf = null;


foreach ($attachments as $attachment) {

    if (
        $existingImage === null &&
        in_array(
            $attachment['mime_type'],
            ['image/jpeg', 'image/png'],
            true
        )
    ) {

        $existingImage = $attachment;
    }

    if (
        $existingPdf === null &&
        $attachment['mime_type']
            === 'application/pdf'
    ) {

        $existingPdf = $attachment;
    }
}


// ========================================
// LOAD EXISTING FORM VALUES
// ========================================

$form = [

    'original_outgoing_no' =>
        (string) $letter['original_outgoing_no'],

    'original_receipt_no' =>
        (string) $letter['original_receipt_no'],

    'file_no' =>
        (string) $letter['file_no'],

    'subject' =>
        (string) $letter['subject'],

    'organization_id' =>
        (string) $letter['organization_id'],

    'sender_name' =>
        (string) $letter['sender_name'],

    'letter_date' =>
        (string) $letter['letter_date'],

    'received_date' =>
        (string) $letter['received_date'],

    'registration_date' =>
        (string) $letter['registration_date'],

    'urgency' =>
        (string) $letter['urgency'],

    'confidentiality' =>
        (string) $letter['confidentiality'],

    'page_count' =>
        (string) $letter['page_count'],

    'approver_name' =>
        (string) $letter['approver_name'],

    'description' =>
        (string) $letter['description']

];


// Original registrar

$adminName = $letter['registrar_name'] ?? '—';


// Preserve compatibility with the create form

$today = (
    new DateTime(
        'now',
        new DateTimeZone('Asia/Kabul')
    )
)->format('Y-m-d');


// ========================================
// PROCESS UPDATE REQUEST
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validate CSRF token

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !verifyCsrfToken($token)
    ) {

        http_response_code(403);

        exit('Invalid CSRF token.');
    }


    // Retrieve submitted form values

    foreach ($form as $key => $value) {

        $submittedValue = $_POST[$key] ?? '';

        $form[$key] = is_string($submittedValue)
            ? trim($submittedValue)
            : '';
    }


    // ====================================
    // VALIDATE REQUIRED FIELDS
    // ====================================

    if ($form['original_outgoing_no'] === '') {

        $errors[] =
            'د مکتوب صادره ګڼه ضروري ده.';
    }

    if ($form['subject'] === '') {

        $errors[] =
            'د مکتوب موضوع ضروري ده.';
    }


    // ====================================
    // VALIDATE FIELD LENGTHS
    // ====================================

    $lengthLimits = [

        'original_outgoing_no' => 50,

        'original_receipt_no' => 50,

        'file_no' => 100,

        'subject' => 500,

        'sender_name' => 200,

        'approver_name' => 200

    ];

    foreach ($lengthLimits as $field => $limit) {

        if (
            mb_strlen(
                $form[$field],
                'UTF-8'
            ) > $limit
        ) {

            $errors[] =
                'د معلوماتو اوږدوالی له ټاکلي حد څخه زیات دی: '
                . $field;
        }
    }

    if (strlen($form['description']) > 65535) {

        $errors[] =
            'د مکتوب تشریحات ډېر اوږده دي.';
    }


    // ====================================
    // VALIDATE ORGANIZATION
    // ====================================

    $organizationId = filter_var(

        $form['organization_id'],

        FILTER_VALIDATE_INT,

        [
            'options' => [
                'min_range' => 1
            ]
        ]

    );

    if (!$organizationId) {

        $errors[] =
            'رالېږونکې اداره انتخاب کړئ.';

    } else {

        $stmt = $pdo->prepare("
            SELECT id

            FROM organizations

            WHERE id = ?

            AND (

                (

                    is_active = 1

                    AND correspondence_direction IN (
                        'incoming',
                        'both'
                    )

                )

                OR id = ?

            )
        ");

        $stmt->execute([

            $organizationId,

            $letter['organization_id']

        ]);

        if (!$stmt->fetchColumn()) {

            $errors[] =
                'انتخاب شوې اداره ناسمه ده.';
        }
    }


    // ====================================
    // VALIDATE DATES
    // ====================================

    $dateFields = [

        'letter_date' =>
            'د مکتوب اصلي نېټه',

        'received_date' =>
            'د ترلاسه کولو نېټه',

        'registration_date' =>
            'د ثبت نېټه'

    ];

    $datesValid = true;

    foreach ($dateFields as $field => $label) {

        if (
            $form[$field] === '' ||
            !incomingValidDate($form[$field])
        ) {

            $errors[] = $label . ' ناسمه ده.';

            $datesValid = false;
        }
    }


    if ($datesValid) {

        if (
            $form['letter_date'] >
            $form['received_date']
        ) {

            $errors[] =
                'د مکتوب اصلي نېټه باید د ترلاسه کولو له نېټې وروسته نه وي.';
        }

        if (
            $form['received_date'] >
            $form['registration_date']
        ) {

            $errors[] =
                'د ترلاسه کولو نېټه باید د ثبت له نېټې وروسته نه وي.';
        }
    }


    // ====================================
    // VALIDATE URGENCY
    // ====================================

    if (!in_array(

        $form['urgency'],

        ['normal', 'urgent'],

        true

    )) {

        $errors[] = 'عاجلیت ناسم دی.';
    }


    // ====================================
    // VALIDATE CONFIDENTIALITY
    // ====================================

    if (!in_array(

        $form['confidentiality'],

        ['secret', 'highly_secret'],

        true

    )) {

        $errors[] = 'محرمیت ناسم دی.';
    }


    // ====================================
    // VALIDATE PAGE COUNT
    // ====================================

    $pageCount = filter_var(

        $form['page_count'],

        FILTER_VALIDATE_INT,

        [
            'options' => [

                'min_range' => 1,

                'max_range' => 65535

            ]
        ]

    );

    if ($pageCount === false) {

        $errors[] =
            'د پاڼو شمېر ناسم دی.';
    }


    // ====================================
    // VALIDATE NEW ATTACHMENTS
    // ====================================

    $files = [];

    if (empty($errors)) {

        try {

            $files = validateIncomingAttachments();

        } catch (InvalidArgumentException $e) {

            $errors[] = $e->getMessage();

        } catch (Throwable $e) {

            error_log($e->getMessage());

            $errors[] =
                'د فایلونو په ارزونه کې ستونزه رامنځته شوه.';
        }
    }


    // ====================================
    // UPDATE DATABASE
    // ====================================

    if (empty($errors)) {

        $savedPaths = [];

        $oldPaths = [];

        $committed = false;

        try {

            $pdo->beginTransaction();


            // Lock the document

            $stmt = $pdo->prepare("
                SELECT id, deleted_at

                FROM incoming_letters

                WHERE id = ?

                FOR UPDATE
            ");

            $stmt->execute([$id]);

            $lockedLetter =
                $stmt->fetch(PDO::FETCH_ASSOC);

            if (
                !$lockedLetter ||
                $lockedLetter['deleted_at'] !== null
            ) {

                throw new RuntimeException(
                    'Document unavailable for editing.'
                );
            }


            // Update document information

            $stmt = $pdo->prepare("
                UPDATE incoming_letters

                SET

                    original_outgoing_no = ?,

                    original_receipt_no = ?,

                    file_no = ?,

                    subject = ?,

                    organization_id = ?,

                    sender_name = ?,

                    letter_date = ?,

                    received_date = ?,

                    registration_date = ?,

                    urgency = ?,

                    confidentiality = ?,

                    page_count = ?,

                    approver_name = ?,

                    description = ?,

                    updated_at = CURRENT_TIMESTAMP

                WHERE id = ?

                AND deleted_at IS NULL
            ");


            $stmt->execute([

                $form['original_outgoing_no'],

                incomingNullable(
                    $form['original_receipt_no']
                ),

                incomingNullable(
                    $form['file_no']
                ),

                $form['subject'],

                $organizationId,

                incomingNullable(
                    $form['sender_name']
                ),

                $form['letter_date'],

                $form['received_date'],

                $form['registration_date'],

                $form['urgency'],

                $form['confidentiality'],

                $pageCount,

                incomingNullable(
                    $form['approver_name']
                ),

                incomingNullable(
                    $form['description']
                ),

                $id

            ]);


            // Replace selected attachments

            updateIncomingAttachments(

                $pdo,

                (string) $id,

                $files,

                $savedPaths,

                $oldPaths

            );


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

                'update',

                'incoming',

                $id,

                'Incoming letter updated: '
                    . $letter['register_no']
                    . '; attachments replaced: '
                    . count($files),

                $_SERVER['REMOTE_ADDR'] ?? null

            ]);


            // Commit transaction

            $pdo->commit();

            $committed = true;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();
            }


            // Remove newly uploaded files

            foreach ($savedPaths as $path) {

                if (is_file($path)) {

                    if (!unlink($path)) {

                        error_log(
                            'Unable to clean failed upload.'
                        );
                    }
                }
            }


            error_log(
                'Incoming update error: '
                . $e->getMessage()
            );

            $errors[] =
                'د مکتوب د سمون پر مهال ستونزه رامنځته شوه.';
        }


        // Cleanup only after successful commit

        if ($committed) {

            removeReplacedIncomingFiles(
                $pdo,
                $oldPaths
            );


            $_SESSION['incoming_success'] =
                'د مکتوب بدلونونه په بریالیتوب سره ثبت شول.';


            header(
                'Location: view.php?id=' . $id
            );

            exit;
        }
    }
}


require_once __DIR__ . '/../../includes/header.php';

?>
<div class="incoming-create-page" dir="rtl">

    <div class="incoming-page-header">

    <div>

        <h1>د وارده مکتوب سمون</h1>

        <p>

            د ثبت ګڼه:

            <?= incomingEscape(
                $letter['register_no']
            ) ?>

        </p>

    </div>

    <a href="index.php"
       class="incoming-back-btn">

        <i class="fas fa-arrow-right"></i>

        بېرته لېست ته

    </a>

</div>

    </div>

    <?php if ($success !== ''): ?>

        <div class="incoming-alert incoming-success">
            <?= incomingEscape($success) ?>
        </div>

    <?php endif; ?>

    <?php if (!empty($errors)): ?>

        <div class="incoming-alert incoming-error">

            <strong>لاندې ستونزې اصلاح کړئ:</strong>

            <ul>

                <?php foreach ($errors as $error): ?>

                    <li><?= incomingEscape($error) ?></li>

                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>

<div class="incoming-edit-notice">

    <i class="fas fa-edit"></i>

    <div>

        <strong>د مکتوب سمون</strong>

        <p>
            د مکتوب معلومات بدلولی شئ،
            خو د ثبت ګڼه نه بدلېږي.
        </p>

    </div>

</div>
    <form method="POST"
      action="edit.php?id=<?= (int) $id ?>"
      enctype="multipart/form-data"
      id="incomingForm">

        <input type="hidden"
       name="csrf_token"
       value="<?= incomingEscape(csrfToken()) ?>">


        <!-- Basic information -->

        <section class="incoming-card">

            <h2>د مکتوب اساسي معلومات</h2>

            <div class="incoming-grid">

                <div class="incoming-field">

    <label>

        د ثبت ګڼه

        <i class="fas fa-lock"></i>

    </label>

    <input
        type="text"
        value="<?= incomingEscape(
            $letter['register_no']
        ) ?>"
        readonly>

    <small>
        د ثبت ګڼه د بدلون وړ نه ده.
    </small>

</div>

                <div class="incoming-field">

                    <label>صادره ګڼه *</label>

                    <input type="text"
                           name="original_outgoing_no"
                           maxlength="50"
                           required
                           value="<?= incomingEscape(
                               $form['original_outgoing_no']
                           ) ?>">

                </div>

                <div class="incoming-field">

                    <label>رسید ګڼه </label>

                    <input type="text"
                           name="original_receipt_no"
                           maxlength="50"
                           required
                           value="<?= incomingEscape(
                               $form['original_receipt_no']
                           ) ?>">

                </div>

                <div class="incoming-field">

                    <label>د دوسیې ګڼه</label>

                    <input type="text"
                           name="file_no"
                           maxlength="100"
                           value="<?= incomingEscape(
                               $form['file_no']
                           ) ?>">

                </div>

                <div class="incoming-field incoming-full">

                    <label>موضوع *</label>

                    <input type="text"
                           name="subject"
                           maxlength="500"
                           required
                           value="<?= incomingEscape(
                               $form['subject']
                           ) ?>">

                </div>

            </div>

        </section>


        <!-- Sending organization -->

        <section class="incoming-card">

            <h2>د رالېږونکې ادارې معلومات</h2>

            <div class="incoming-grid">

                <div class="incoming-field">

                    <label>رالېږونکې اداره *</label>

                    <select name="organization_id" required>

                        <option value="">
                            اداره انتخاب کړئ
                        </option>

                        <?php foreach (
                            $organizations as $organization
                        ): ?>

                            <option
                                value="<?= (int) $organization['id'] ?>"
                                <?= (string) $organization['id']
                                    === $form['organization_id']
                                    ? 'selected' : '' ?>>

                                <?= incomingEscape(
                                    $organization['organization_name']
                                ) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="incoming-field">

                    <label>رالېږونکی شخص</label>

                    <input type="text"
                           name="sender_name"
                           maxlength="200"
                           value="<?= incomingEscape(
                               $form['sender_name']
                           ) ?>">

                </div>

            </div>

        </section>


        <!-- Document dates -->

        <section class="incoming-card">

            <h2>د مکتوب نېټې</h2>

            <div class="incoming-grid incoming-grid-three">

                <div class="incoming-field">

                    <label>د مکتوب اصلي نېټه *</label>

                    <input type="date"
                           name="letter_date"
                           required
                           value="<?= incomingEscape(
                               $form['letter_date']
                           ) ?>">

                </div>

                <div class="incoming-field">

                    <label>د ترلاسه کولو نېټه *</label>

                    <input type="date"
                           name="received_date"
                           required
                           value="<?= incomingEscape(
                               $form['received_date']
                           ) ?>">

                </div>

                <div class="incoming-field">

                    <label>د ثبت نېټه *</label>

                    <input type="date"
                           name="registration_date"
                           required
                           value="<?= incomingEscape(
                               $form['registration_date']
                           ) ?>">

                </div>

            </div>

        </section>


        <!-- Additional information -->

        <section class="incoming-card">

            <h2>اضافي معلومات</h2>

            <div class="incoming-grid">

                <div class="incoming-field">

                    <label>عاجلیت</label>

                    <select name="urgency">

                        <option value="normal"
                            <?= $form['urgency'] === 'normal'
                                ? 'selected' : '' ?>>
                            عادي
                        </option>

                        <option value="urgent"
                            <?= $form['urgency'] === 'urgent'
                                ? 'selected' : '' ?>>
                            عاجل
                        </option>

                    </select>

                </div>

                <div class="incoming-field">

                    <label>محرمیت</label>

                    <select name="confidentiality">

                        <option value="secret"
                            <?= $form['confidentiality'] === 'secret'
                                ? 'selected' : '' ?>>
                            محرم
                        </option>

                        <option value="highly_secret"
                            <?= $form['confidentiality'] === 'highly_secret'
                                ? 'selected' : '' ?>>
                            ډېر محرم
                        </option>

                    </select>

                </div>

                <div class="incoming-field">

                    <label>د پاڼو شمېر *</label>

                    <input type="number"
                           name="page_count"
                           min="1"
                           max="65535"
                           required
                           value="<?= incomingEscape(
                               $form['page_count']
                           ) ?>">

                </div>

                <div class="incoming-field">

                    <label>تأیید کوونکی</label>

                    <input type="text"
                           name="approver_name"
                           maxlength="200"
                           value="<?= incomingEscape(
                               $form['approver_name']
                           ) ?>">

                </div>

                <div class="incoming-field incoming-full">

                    <label>تشریحات</label>

                    <textarea name="description"
                              rows="4"><?= incomingEscape(
                                  $form['description']
                              ) ?></textarea>

                </div>

            </div>

        </section>


        <!-- Attachments -->

        <section class="incoming-card">

            <h2>د مکتوب اړوند فایلونه</h2>

            <div class="incoming-grid">

                <div class="incoming-field">

                    <label>د مکتوب عکس</label>

                    <div class="incoming-upload">

                        <input type="file"
                               name="document_image"
                               id="incomingImage"
                               accept="image/jpeg,image/png">

                        <small>JPG, PNG — 10 MB</small>

                        <img id="incomingImagePreview"
                             alt="د مکتوب عکس"
                             hidden>

                        <button type="button"
                                id="removeIncomingImage"
                                class="incoming-remove-file"
                                hidden>
                            عکس لرې کول
                        </button>

                    </div>

                </div>

                <div class="incoming-field">

                    <label>د مکتوب PDF فایل</label>

                    <div class="incoming-upload">

                        <input type="file"
                               name="document_pdf"
                               id="incomingPdf"
                               accept="application/pdf">

                        <small>PDF — 50 MB</small>

                        <div id="incomingPdfPreview"
                             class="incoming-pdf-preview"
                             hidden>
                        </div>

                        <button type="button"
                                id="removeIncomingPdf"
                                class="incoming-remove-file"
                                hidden>
                            فایل لرې کول
                        </button>

                    </div>

                </div>

            </div>

        </section>


        <!-- Registrar -->

        <section class="incoming-card">

            <h2>د ثبت کوونکي معلومات</h2>

            <div class="incoming-field">

                <label>ثبت کوونکی</label>

                <input type="text"
                       readonly
                       value="<?= incomingEscape($adminName) ?>">

            </div>

        </section>


        <!-- Form actions -->

        <div class="incoming-form-actions">

            <button type="submit"
                    id="incomingSubmit"
                    class="incoming-update-btn"
                    data-loading-text="بدلونونه ثبتېږي...">

                مکتوب ثبتول

            </button>

          <a href="index.php"
   class="incoming-cancel-btn">

    لغوه کول

</a>

        </div>

    </form>

</div>

<script src="<?= BASE_URL ?>/assets/js/incoming.js?v=1"
        defer></script>

<?php

require_once __DIR__ . '/../../includes/footer.php';

?>