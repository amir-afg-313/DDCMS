<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();

$page_title = 'د وارده مکتوب ثبتول';

$errors = [];
$success = '';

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

// Current date in Afghanistan

$today = (new DateTime(
    'now',
    new DateTimeZone('Asia/Kabul')
))->format('Y-m-d');

// Current administrator

$adminId = (int) $_SESSION['admin_id'];

$stmt = $pdo->prepare("
    SELECT full_name
    FROM users
    WHERE id = ?
    AND is_active = 1
    LIMIT 1
");

$stmt->execute([$adminId]);

$adminName = $stmt->fetchColumn();

if ($adminName === false) {
    http_response_code(403);
    exit('Access denied.');
}

// Load organizations

$organizations = $pdo->query("
    SELECT id, organization_name
    FROM organizations
    WHERE is_active = 1
    AND correspondence_direction IN (
        'incoming', 'both'
    )
    ORDER BY organization_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Default form values

$form = [
    'original_outgoing_no' => '',
    'original_receipt_no' => '',
    'file_no' => '',
    'subject' => '',
    'organization_id' => '',
    'sender_name' => '',
    'letter_date' => '',
    'received_date' => $today,
    'registration_date' => $today,
    'urgency' => 'normal',
    'confidentiality' => 'secret',
    'page_count' => '1',
    'approver_name' => '',
    'description' => ''
];

// Success message

if (isset($_SESSION['incoming_success'])) {

    $success = $_SESSION['incoming_success'];

    unset($_SESSION['incoming_success']);
}

// Process registration

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {

        http_response_code(403);

        exit('Invalid CSRF token.');
    }

    foreach ($form as $key => $value) {

        $form[$key] = isset($_POST[$key])
            && is_string($_POST[$key])
            ? trim($_POST[$key])
            : '';
    }

    // Required fields

    if ($form['original_outgoing_no'] === '') {
        $errors[] = 'صادره ګڼه ولیکئ.';
    }

    if ($form['subject'] === '') {
        $errors[] = 'د مکتوب موضوع ولیکئ.';
    }

    // Validate field lengths

    $limits = [
        'original_outgoing_no' => 50,
        'original_receipt_no' => 50,
        'file_no' => 100,
        'subject' => 500,
        'sender_name' => 200,
        'approver_name' => 200
    ];

    foreach ($limits as $field => $limit) {

        if (mb_strlen($form[$field]) > $limit) {

            $errors[] =
                'د معلوماتو اوږدوالی له ټاکلي حد څخه زیات دی: '
                . $field;
        }
    }

    // Validate organization

    $organizationId = filter_var(
        $form['organization_id'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if (!$organizationId) {

        $errors[] = 'رالېږونکې اداره انتخاب کړئ.';

    } else {

        $stmt = $pdo->prepare("
    SELECT id
    FROM organizations
    WHERE id = ?
    AND is_active = 1
    AND correspondence_direction IN (
        'incoming', 'both'
    )
");

$stmt->execute([$organizationId]);

if (!$stmt->fetchColumn()) {
    $errors[] = 'انتخاب شوې اداره ناسمه ده.';
}
    }

    // Validate all three dates

    $dateFields = [
        'letter_date' => 'د مکتوب نېټه',
        'received_date' => 'د ترلاسه کولو نېټه',
        'registration_date' => 'د ثبت نېټه'
    ];

    foreach ($dateFields as $field => $label) {

        if (!incomingValidDate($form[$field])) {

            $errors[] = $label . ' په سمه توګه ولیکئ.';
        }
    }

    // Validate chronological order

    if (
        incomingValidDate($form['letter_date']) &&
        incomingValidDate($form['received_date']) &&
        $form['letter_date'] > $form['received_date']
    ) {

        $errors[] =
            'د مکتوب نېټه باید د ترلاسه کولو له نېټې وروسته نه وي.';
    }

    if (
        incomingValidDate($form['received_date']) &&
        incomingValidDate($form['registration_date']) &&
        $form['received_date'] > $form['registration_date']
    ) {

        $errors[] =
            'د ترلاسه کولو نېټه باید د ثبت له نېټې وروسته نه وي.';
    }

    // Validate urgency

    if (!in_array(
        $form['urgency'],
        ['normal', 'urgent'],
        true
    )) {

        $errors[] = 'د عاجلیت ډول ناسم دی.';
    }

    // Validate confidentiality

    if (!in_array(
        $form['confidentiality'],
        ['secret', 'highly_secret'],
        true
    )) {

        $errors[] = 'د محرمیت ډول ناسم دی.';
    }

    // Validate page count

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

        $errors[] = 'د پاڼو شمېر ناسم دی.';
    }

    // Validate attachments

    $attachments = [];

    if (empty($errors)) {

        try {

            $attachments = validateIncomingAttachments();

        } catch (InvalidArgumentException $e) {

            $errors[] = $e->getMessage();

        } catch (Throwable $e) {

            error_log($e->getMessage());

            $errors[] = 'د فایلونو په کتنه کې ستونزه رامنځته شوه.';
        }
    }

    // Save incoming letter

    if (empty($errors)) {

        $savedPaths = [];

        try {

            $pdo->beginTransaction();

            // Generate independent incoming register number

            $registerNo = generateRegisterNo(
                $pdo,
                'incoming'
            );

            $stmt = $pdo->prepare("
                INSERT INTO incoming_letters (
                    register_no,
                    original_outgoing_no,
                    original_receipt_no,
                    file_no,
                    subject,
                    organization_id,
                    sender_name,
                    letter_date,
                    received_date,
                    registration_date,
                    urgency,
                    confidentiality,
                    page_count,
                    approver_name,
                    description,
                    created_by
                )
                VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?, ?, ?
                )
            ");

            $stmt->execute([
                $registerNo,
                $form['original_outgoing_no'],
                incomingNullable(
                    $form['original_receipt_no']
                ),
                incomingNullable($form['file_no']),
                $form['subject'],
                $organizationId,
                incomingNullable($form['sender_name']),
                $form['letter_date'],
                $form['received_date'],
                $form['registration_date'],
                $form['urgency'],
                $form['confidentiality'],
                $pageCount,
                incomingNullable($form['approver_name']),
                incomingNullable($form['description']),
                $adminId
            ]);

            $incomingId = $pdo->lastInsertId();

            // Save attachments

            saveIncomingAttachments(
                $pdo,
                $incomingId,
                $attachments,
                $savedPaths
            );

            // Audit log

            $audit = $pdo->prepare("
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

            $audit->execute([
                $adminId,
                'create',
                'incoming',
                $incomingId,
                'Incoming letter registered: ' . $registerNo,
                $_SERVER['REMOTE_ADDR'] ?? null
            ]);

            $pdo->commit();

            $_SESSION['incoming_success'] =
                'وارده مکتوب په بریالیتوب ثبت شو. د ثبت ګڼه: '
                . $registerNo;

            header(
                'Location: ' .
                BASE_URL .
                '/admin/incoming/create.php'
            );

            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();
            }

            // Remove files if database transaction fails

            foreach ($savedPaths as $path) {

                if (is_file($path)) {
                    unlink($path);
                }
            }

            error_log($e->getMessage());

            $errors[] =
                'د مکتوب د ثبت پر مهال ستونزه رامنځته شوه.';
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';

?>
<div class="incoming-create-page" dir="rtl">

    <div class="incoming-page-header">

        <div>
            <h1>د وارده مکتوب ثبتول</h1>
            <p>د نوي وارده مکتوب معلومات ثبت کړئ.</p>
        </div>

        <a href="<?= BASE_URL ?>/admin/dashboard.php"
           class="incoming-back-btn">
            بېرته ډشبورډ ته
        </a>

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


    <form method="POST"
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

                    <label>د ثبت ګڼه</label>

                    <input type="text"
                           value="په اتومات ډول ټاکل کېږي"
                           readonly>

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
                    class="incoming-submit-btn">

                مکتوب ثبتول

            </button>

            <a href="<?= BASE_URL ?>/admin/dashboard.php"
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