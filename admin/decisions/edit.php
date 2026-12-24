
<?php

require_once '../../config/database.php';
require_once '../../includes/auth.php';
require_once '../../includes/functions.php';

requireLogin();

$page_title = 'د فیصلې سمون';

$errors = [];


/* =====================================
   HELPER FUNCTIONS
===================================== */

function decisionEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function decisionNullable(string $value): ?string
{
    return $value === '' ? null : $value;
}

function decisionValidDate(string $date): bool
{
    $parsed = DateTime::createFromFormat(
        '!Y-m-d',
        $date
    );

    return $parsed !== false
        && $parsed->format('Y-m-d') === $date;
}


/* =====================================
   VALIDATE DECISION ID
===================================== */

$id = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$id) {

    header('Location: index.php');
    exit;
}


/* =====================================
   CURRENT ADMIN AND DATE
===================================== */

$adminId = (int) $_SESSION['admin_id'];

$today = (
    new DateTimeImmutable(
        'now',
        new DateTimeZone('Asia/Kabul')
    )
)->format('Y-m-d');


/* =====================================
   FETCH ACTIVE DECISION
===================================== */

$stmt = $pdo->prepare("
    SELECT

        dl.*,

        u.full_name AS registrar_name

    FROM decision_letters dl

    LEFT JOIN users u
        ON u.id = dl.created_by

    WHERE dl.id = ?

    AND dl.deleted_at IS NULL

    LIMIT 1
");

$stmt->execute([$id]);

$decision = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$decision) {

    $_SESSION['decision_error'] =
        'فیصله پیدا نه شوه یا ارشیف شوې ده.';

    header('Location: index.php');
    exit;
}


/* =====================================
   ORIGINAL REGISTRAR
===================================== */

$registrar = [

    'full_name' => $decision['registrar_name']

];


/* =====================================
   PREFILL FORM
===================================== */

$form = [

    'file_no' =>
        $decision['file_no'] ?? '',

    'decision_date' =>
        $decision['decision_date'] ?? '',

    'decision_maker' =>
        $decision['decision_maker'] ?? '',

    'first_party_name' =>
        $decision['first_party_name'] ?? '',

    'first_party_father_name' =>
        $decision['first_party_father_name'] ?? '',

    'first_party_province' =>
        $decision['first_party_province'] ?? '',

    'first_party_district' =>
        $decision['first_party_district'] ?? '',

    'second_party_name' =>
        $decision['second_party_name'] ?? '',

    'second_party_father_name' =>
        $decision['second_party_father_name'] ?? '',

    'second_party_province' =>
        $decision['second_party_province'] ?? '',

    'second_party_district' =>
        $decision['second_party_district'] ?? '',

    'summary' =>
        $decision['summary'] ?? ''

];


/* =====================================
   FETCH EXISTING ATTACHMENTS
===================================== */

$stmt = $pdo->prepare("
    SELECT

        id,
        file_name,
        mime_type,
        file_size

    FROM document_attachments

    WHERE decision_id = ?

    ORDER BY id ASC
");

$stmt->execute([$id]);

$attachments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$existingImage = null;

$existingPdf = null;

foreach ($attachments as $attachment) {

    if (in_array(
        $attachment['mime_type'],
        ['image/jpeg', 'image/png'],
        true
    )) {

        $existingImage = $attachment;

    } elseif (
        $attachment['mime_type'] === 'application/pdf'
    ) {

        $existingPdf = $attachment;
    }
}


/* =====================================
   PROCESS UPDATE
===================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {


    /* CSRF Protection */

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token)
        ||
        !verifyCsrfToken($token)
    ) {

        http_response_code(403);

        exit('ناسمه غوښتنه.');
    }


    /* Read Submitted Values */

    foreach ($form as $key => $value) {

        $form[$key] = isset($_POST[$key])
            && is_string($_POST[$key])
            ? trim($_POST[$key])
            : '';
    }


    /* Required Fields */

    $requiredFields = [

        'decision_date' => 'د فیصلې نېټه',

        'decision_maker' => 'فیصله کوونکی',

        'first_party_name' => 'د لومړي طرف نوم',

        'second_party_name' => 'د دوهم طرف نوم',

        'summary' => 'د فیصلې خلاصه'

    ];

    foreach ($requiredFields as $field => $label) {

        if ($form[$field] === '') {

            $errors[] = $label . ' اړین دی.';
        }
    }


    /* Validate Field Lengths */

    $maxLengths = [

        'file_no' => 100,

        'decision_maker' => 200,

        'first_party_name' => 200,

        'first_party_father_name' => 200,

        'first_party_province' => 100,

        'first_party_district' => 100,

        'second_party_name' => 200,

        'second_party_father_name' => 200,

        'second_party_province' => 100,

        'second_party_district' => 100

    ];

    foreach ($maxLengths as $field => $maxLength) {

        if (
            mb_strlen(
                $form[$field],
                'UTF-8'
            ) > $maxLength
        ) {

            $errors[] =
                'د معلوماتو اوږدوالی له ټاکلي حد څخه زیات دی: '
                . $field;
        }
    }


    /* Validate Decision Date */

    if (
        $form['decision_date'] !== ''
        &&
        !decisionValidDate($form['decision_date'])
    ) {

        $errors[] = 'د فیصلې نېټه ناسمه ده.';

    } elseif ($form['decision_date'] > $today) {

        $errors[] =
            'د فیصلې نېټه باید له نن ورځې وروسته نه وي.';
    }


    /* Validate Summary */

    if (strlen($form['summary']) > 65535) {

        $errors[] = 'د فیصلې خلاصه ډېره اوږده ده.';
    }


    /* Validate New Attachments */

    $files = [];

    if (empty($errors)) {

        try {

            $files = validateDecisionAttachments();

        } catch (Throwable $e) {

            $errors[] = $e->getMessage();
        }
    }


    /* =====================================
       UPDATE DATABASE
    ===================================== */

    if (empty($errors)) {

        $savedPaths = [];

        $oldPaths = [];

        $updateSucceeded = false;

        try {

            $pdo->beginTransaction();


            /* Lock Active Decision */

            $stmt = $pdo->prepare("
                SELECT id
                FROM decision_letters
                WHERE id = ?
                AND deleted_at IS NULL
                FOR UPDATE
            ");

            $stmt->execute([$id]);

            if (!$stmt->fetchColumn()) {

                throw new RuntimeException(
                    'Decision is unavailable or archived.'
                );
            }


            /* Update Decision Information */

            $stmt = $pdo->prepare("
                UPDATE decision_letters

                SET

                    file_no = ?,

                    decision_date = ?,

                    decision_maker = ?,

                    first_party_name = ?,

                    first_party_father_name = ?,

                    first_party_province = ?,

                    first_party_district = ?,

                    second_party_name = ?,

                    second_party_father_name = ?,

                    second_party_province = ?,

                    second_party_district = ?,

                    summary = ?,

                    updated_at = CURRENT_TIMESTAMP

                WHERE id = ?

                AND deleted_at IS NULL
            ");

            $stmt->execute([

                decisionNullable(
                    $form['file_no']
                ),

                $form['decision_date'],

                $form['decision_maker'],

                $form['first_party_name'],

                decisionNullable(
                    $form['first_party_father_name']
                ),

                decisionNullable(
                    $form['first_party_province']
                ),

                decisionNullable(
                    $form['first_party_district']
                ),

                $form['second_party_name'],

                decisionNullable(
                    $form['second_party_father_name']
                ),

                decisionNullable(
                    $form['second_party_province']
                ),

                decisionNullable(
                    $form['second_party_district']
                ),

                $form['summary'],

                $id

            ]);


            /* Replace Selected Attachments */

            updateDecisionAttachments(

                $pdo,

                (string) $id,

                $files,

                $savedPaths,

                $oldPaths

            );


            /* Audit Log */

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

                'decision',

                $id,

                'Updated decision: '
                    . $decision['register_no'],

                $_SERVER['REMOTE_ADDR'] ?? null

            ]);


            /* Commit Changes */

            $pdo->commit();

            $updateSucceeded = true;


        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();
            }

            foreach ($savedPaths as $path) {

                if (is_file($path)) {

                    unlink($path);
                }
            }

            error_log(
                'Decision update error: '
                . $e->getMessage()
            );

            $errors[] =
                'د فیصلې د سمون پر مهال ستونزه رامنځته شوه.';
        }


        /* Remove Old Files After Successful Commit */

        if ($updateSucceeded) {

            try {

                removeReplacedDecisionFiles(
                    $pdo,
                    $oldPaths
                );

            } catch (Throwable $e) {

                error_log(
                    'Decision file cleanup error: '
                    . $e->getMessage()
                );
            }

            $_SESSION['decision_success'] =
                'فیصله په بریالیتوب سره اصلاح شوه.';

            header(
                'Location: view.php?id=' . $id
            );

            exit;
        }
    }
}

?>


<?php require_once '../../includes/header.php'; ?>

<div class="decision-page module-decisions decision-edit-page"
     dir="rtl">

    <!-- Page Header -->

    <div class="decision-page-header">

        <div class="decision-heading">

            <div class="decision-heading-icon">
                <i class="fa-solid fa-scale-balanced"></i>
            </div>

            <div>
                <h1>د فیصلې سمون</h1>

<p>
    د ثبت ګڼه:
    <?= decisionEscape($decision['register_no']) ?>
</p>
            </div>

        </div>

        <a href="view.php?id=<?= $id ?>"
   class="decision-back-btn">

    <i class="fa-solid fa-arrow-right"></i>

    بېرته

</a>

    </div>


    <!-- Validation Errors -->

    <?php if (!empty($errors)): ?>

        <div class="decision-alert decision-alert-error">

            <i class="fa-solid fa-circle-exclamation"></i>

            <div>
                <strong>لاندې ستونزې اصلاح کړئ:</strong>

                <ul>
                    <?php foreach ($errors as $error): ?>

                        <li><?= decisionEscape($error) ?></li>

                    <?php endforeach; ?>
                </ul>
            </div>

        </div>

    <?php endif; ?>


    <!-- Registration Form -->

    <form method="POST"
      action="edit.php?id=<?= $id ?>"
      enctype="multipart/form-data"
      id="decisionForm">

    <input type="hidden"
           name="csrf_token"
           value="<?= decisionEscape(csrfToken()) ?>">

        <!-- General Information -->

        <section class="decision-card">

            <div class="decision-card-header">

                <i class="fa-solid fa-file-lines"></i>

                <h2>د فیصلې عمومي معلومات</h2>

            </div>

            <div class="decision-card-body">

                <div class="decision-grid decision-grid-four">



                    <div class="decision-field">

                        <label for="file_no">
                            د دوسیې ګڼه
                        </label>

                        <input type="text"
                               id="file_no"
                               name="file_no"
                               maxlength="100"
                               value="<?= decisionEscape($form['file_no']) ?>"
                               placeholder="د دوسیې ګڼه">

                    </div>


                    <div class="decision-field">

                        <label for="decision_date">
                            د فیصلې نېټه
                            <span class="decision-required">*</span>
                        </label>

                        <input type="date"
                               id="decision_date"
                               name="decision_date"
                               max="<?= decisionEscape($today) ?>"
                               value="<?= decisionEscape($form['decision_date']) ?>"
                               required>

                    </div>


                    <div class="decision-field">

                        <label for="decision_maker">
                            فیصله کوونکی
                            <span class="decision-required">*</span>
                        </label>

                        <input type="text"
                               id="decision_maker"
                               name="decision_maker"
                               maxlength="200"
                               value="<?= decisionEscape($form['decision_maker']) ?>"
                               placeholder="د فیصله کوونکي نوم"
                               required>

                    </div>

                </div>

            </div>

        </section>


        <!-- Both Parties -->

        <div class="decision-parties">

            <?php

            $parties = [

                'first' => [
                    'title' => 'د لومړي طرف معلومات',
                    'number' => '۱'
                ],

                'second' => [
                    'title' => 'د دوهم طرف معلومات',
                    'number' => '۲'
                ]

            ];

            $partyFields = [

                'name' => [
                    'label' => 'نوم',
                    'max' => 200,
                    'required' => true
                ],

                'father_name' => [
                    'label' => 'د پلار نوم',
                    'max' => 200,
                    'required' => false
                ],

                'province' => [
                    'label' => 'ولایت',
                    'max' => 100,
                    'required' => false
                ],

                'district' => [
                    'label' => 'ولسوالي',
                    'max' => 100,
                    'required' => false
                ]

            ];

            ?>

            <?php foreach ($parties as $key => $party): ?>

                <section class="decision-card
                                decision-party-card
                                decision-party-<?= $key ?>">

                    <div class="decision-card-header">

                        <div class="decision-party-number">
                            <?= $party['number'] ?>
                        </div>

                        <h2><?= decisionEscape($party['title']) ?></h2>

                        <i class="fa-solid fa-user decision-party-icon"></i>

                    </div>

                    <div class="decision-card-body">

                        <div class="decision-grid decision-grid-two">

                            <?php foreach ($partyFields as $field => $info): ?>

                                <?php
                                $fieldName = $key . '_party_' . $field;
                                ?>

                                <div class="decision-field">

                                    <label for="<?= $fieldName ?>">

                                        <?= decisionEscape($info['label']) ?>

                                        <?php if ($info['required']): ?>

                                            <span class="decision-required">*</span>

                                        <?php endif; ?>

                                    </label>

                                    <input type="text"
                                           id="<?= $fieldName ?>"
                                           name="<?= $fieldName ?>"
                                           maxlength="<?= $info['max'] ?>"
                                           value="<?= decisionEscape($form[$fieldName]) ?>"
                                           placeholder="<?= decisionEscape($info['label']) ?>"
                                           <?= $info['required'] ? 'required' : '' ?>>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    </div>

                </section>

            <?php endforeach; ?>

        </div>


        <!-- Decision Summary -->

        <section class="decision-card">

            <div class="decision-card-header">

                <i class="fa-solid fa-align-right"></i>

                <h2>د فیصلې لنډیز</h2>

            </div>

            <div class="decision-card-body">

                <div class="decision-field">

                    <label for="summary">

                        د فیصلې بشپړ معلومات

                        <span class="decision-required">*</span>

                    </label>

                    <textarea id="summary"
                              name="summary"
                              rows="4"
                              placeholder="د فیصلې لنډیز دلته ولیکئ..."
                              required><?= decisionEscape($form['summary']) ?></textarea>

                    <small id="decisionSummaryCount"
                           class="decision-character-count"
                           aria-live="polite">
                        ۰ توري
                    </small>

                </div>

            </div>

        </section>


        <!-- Attachments -->

        <section class="decision-card">

            <div class="decision-card-header">

                <i class="fa-solid fa-paperclip"></i>

                <h2>د فیصلې ضمیمې</h2>

                <span class="decision-optional-label">
                    اختیاري
                </span>

            </div>
<div class="decision-replacement-notice">

    <i class="fa-solid fa-circle-info"></i>

    که نوی فایل انتخاب نه کړئ،
    پخوانی فایل به پر خپل ځای پاتې شي.

</div>
            <div class="decision-card-body">

                <div class="decision-grid decision-grid-two">

<?php if ($existingImage): ?>

    <div class="decision-existing-file">

        <a href="attachment.php?id=<?= (int) $existingImage['id'] ?>"
           target="_blank"
           rel="noopener"
           class="decision-existing-thumbnail">

            <img src="attachment.php?id=<?= (int) $existingImage['id'] ?>"
                 alt="موجود عکس">

        </a>

        <div class="decision-existing-info">

            <span>موجود عکس</span>

            <strong>

                <?= decisionEscape(
                    $existingImage['file_name']
                ) ?>

            </strong>

        </div>

        <a href="attachment.php?id=<?= (int) $existingImage['id'] ?>"
           target="_blank"
           rel="noopener"
           class="decision-existing-view"
           title="عکس کتل"
           aria-label="عکس کتل">

            <i class="fa-solid fa-eye"></i>

        </a>

    </div>

<?php endif; ?>
                    <!-- Image Upload -->

                    <div class="decision-upload-container">

                        <label for="decisionImage"
                               class="decision-upload-box">

                            <div class="decision-upload-icon image-icon">

                                <i class="fa-solid fa-image"></i>

                            </div>

                            <strong>د فیصلې عکس</strong>

                            <small>JPG / PNG — تر 10 MB پورې</small>

                            <span class="decision-choose-file">

                                <i class="fa-solid fa-upload"></i>

                                عکس انتخاب کړئ

                            </span>

                        </label>

                        <input type="file"
                               id="decisionImage"
                               name="decision_image"
                               class="decision-file-input"
                               accept="image/jpeg,image/png">

                        <div id="decisionImagePreview"
                             class="decision-file-preview"
                             hidden>

                            <img id="decisionPreviewImage"
                                 alt="د فیصلې عکس">

                            <span id="decisionImageName"></span>

                            <button type="button"
                                    id="removeDecisionImage"
                                    class="decision-remove-file"
                                    aria-label="عکس لرې کول">

                                <i class="fa-solid fa-xmark"></i>

                            </button>

                        </div>

                    </div>


                    <!-- PDF Upload -->
<?php if ($existingPdf): ?>

    <div class="decision-existing-file">

        <div class="decision-existing-pdf">

            <i class="fa-solid fa-file-pdf"></i>

        </div>

        <div class="decision-existing-info">

            <span>موجود PDF</span>

            <strong>

                <?= decisionEscape(
                    $existingPdf['file_name']
                ) ?>

            </strong>

        </div>

        <a href="attachment.php?id=<?= (int) $existingPdf['id'] ?>"
           target="_blank"
           rel="noopener"
           class="decision-existing-view"
           title="PDF کتل"
           aria-label="PDF کتل">

            <i class="fa-solid fa-eye"></i>

        </a>

    </div>

<?php endif; ?>
                    <div class="decision-upload-container">

                        <label for="decisionPdf"
                               class="decision-upload-box">

                            <div class="decision-upload-icon pdf-icon">

                                <i class="fa-solid fa-file-pdf"></i>

                            </div>

                            <strong>د فیصلې PDF فایل</strong>

                            <small>PDF — تر 50 MB پورې</small>

                            <span class="decision-choose-file">

                                <i class="fa-solid fa-upload"></i>

                                فایل انتخاب کړئ

                            </span>

                        </label>

                        <input type="file"
                               id="decisionPdf"
                               name="decision_pdf"
                               class="decision-file-input"
                               accept="application/pdf">

                        <div id="decisionPdfPreview"
                             class="decision-file-preview"
                             hidden>

                            <i class="fa-solid fa-file-pdf decision-pdf-preview-icon"></i>

                            <span id="decisionPdfName"></span>

                            <button type="button"
                                    id="removeDecisionPdf"
                                    class="decision-remove-file"
                                    aria-label="PDF لرې کول">

                                <i class="fa-solid fa-xmark"></i>

                            </button>

                        </div>

                    </div>

                </div>

            </div>

        </section>


        <!-- Registrar and Form Actions -->

        <section class="decision-card decision-bottom-card">

            <div class="decision-registrar">

                <div class="decision-registrar-icon">

                    <i class="fa-solid fa-user-shield"></i>

                </div>

                <div>

                    <small>ثبت کوونکی</small>

                    <strong>
                        <?= decisionEscape($registrar['full_name']) ?>
                    </strong>

                </div>

            </div>

            <div class="decision-form-actions">

    <button type="submit"
            id="decisionSubmit"
            class="decision-submit-btn decision-update-btn"
            data-loading-text="بدلونونه ثبتېږي...">

        <i class="fa-solid fa-floppy-disk"></i>

        بدلونونه ثبتول

    </button>

    <a href="view.php?id=<?= $id ?>"
       class="decision-cancel-btn">

        <i class="fa-solid fa-xmark"></i>

        لغوه کول

    </a>

</div>

        </section>

    </form>

</div>

<script src="<?= BASE_URL ?>/assets/js/decisions.js" defer></script>

<?php require_once '../../includes/footer.php'; ?>
