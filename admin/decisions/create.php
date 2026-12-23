<?php

require_once '../../config/database.php';
require_once '../../includes/auth.php';
require_once '../../includes/functions.php';

requireLogin();

$page_title = 'د نوې فیصلې ثبتول';

$errors = [];

/* =========================================
   HELPER FUNCTIONS
========================================= */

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
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsed !== false &&
           $parsed->format('Y-m-d') === $date;
}


/* =========================================
   CURRENT ADMINISTRATOR
========================================= */

$adminId = (int) $_SESSION['admin_id'];

$stmt = $pdo->prepare("
    SELECT full_name
    FROM users
    WHERE id = ?
      AND is_active = 1
    LIMIT 1
");

$stmt->execute([$adminId]);

$registrar = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$registrar) {

    http_response_code(403);

    exit('د کارونکي حساب فعال نه دی.');
}


/* =========================================
   CURRENT DATE
========================================= */

$today = (
    new DateTimeImmutable(
        'now',
        new DateTimeZone('Asia/Kabul')
    )
)->format('Y-m-d');


/* =========================================
   DEFAULT FORM VALUES
========================================= */

$form = [

    'file_no' => '',

    'decision_date' => $today,

    'decision_maker' => '',

    'first_party_name' => '',

    'first_party_father_name' => '',

    'first_party_province' => '',

    'first_party_district' => '',

    'second_party_name' => '',

    'second_party_father_name' => '',

    'second_party_province' => '',

    'second_party_district' => '',

    'summary' => ''

];


/* =========================================
   PROCESS REGISTRATION
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* CSRF validation */

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !verifyCsrfToken($token)
    ) {
        http_response_code(403);

        exit('غوښتنه اعتبار نه لري.');
    }


    /* Collect submitted information */

    foreach ($form as $field => $default) {

        $value = $_POST[$field] ?? '';

        $form[$field] = is_string($value)
            ? trim($value)
            : '';
    }


    /* =====================================
       REQUIRED FIELDS
    ===================================== */

    $requiredFields = [

        'decision_date' =>
            'د فیصلې نېټه',

        'decision_maker' =>
            'فیصله کوونکی',

        'first_party_name' =>
            'د لومړي طرف نوم',

        'second_party_name' =>
            'د دوهم طرف نوم',

        'summary' =>
            'د فیصلې لنډیز'

    ];

    foreach ($requiredFields as $field => $label) {

        if ($form[$field] === '') {

            $errors[] = $label . ' اړین دی.';
        }
    }


    /* =====================================
       FIELD LENGTH VALIDATION
    ===================================== */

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

    $fieldLabels = [

        'file_no' => 'د دوسیې ګڼه',

        'decision_maker' => 'فیصله کوونکی',

        'first_party_name' => 'د لومړي طرف نوم',

        'first_party_father_name' =>
            'د لومړي طرف د پلار نوم',

        'first_party_province' =>
            'د لومړي طرف ولایت',

        'first_party_district' =>
            'د لومړي طرف ولسوالي',

        'second_party_name' =>
            'د دوهم طرف نوم',

        'second_party_father_name' =>
            'د دوهم طرف د پلار نوم',

        'second_party_province' =>
            'د دوهم طرف ولایت',

        'second_party_district' =>
            'د دوهم طرف ولسوالي'

    ];

    foreach ($maxLengths as $field => $maxLength) {

        if (
            mb_strlen($form[$field], 'UTF-8')
            > $maxLength
        ) {

            $errors[] = $fieldLabels[$field]
                . ' باید تر '
                . $maxLength
                . ' تورو زیات نه وي.';
        }
    }


    /* =====================================
       DATE VALIDATION
    ===================================== */

    if ($form['decision_date'] !== '') {

        if (!decisionValidDate(
            $form['decision_date']
        )) {

            $errors[] = 'د فیصلې نېټه سمه نه ده.';

        } elseif ($form['decision_date'] > $today) {

            $errors[] =
                'د فیصلې نېټه باید له نن څخه وروسته نه وي.';
        }
    }


    /* =====================================
       SUMMARY VALIDATION
    ===================================== */

    if (strlen($form['summary']) > 65535) {

        $errors[] =
            'د فیصلې لنډیز له ټاکلي حد څخه زیات دی.';
    }


    /* =====================================
       ATTACHMENT VALIDATION
    ===================================== */

    $attachments = [];

    if (empty($errors)) {

        try {

            $attachments = validateDecisionAttachments();

        } catch (RuntimeException $e) {

            $errors[] = $e->getMessage();
        }
    }


    /* =====================================
       SAVE DECISION
    ===================================== */

    if (empty($errors)) {

        $savedPaths = [];

        try {

            $pdo->beginTransaction();


            /* Generate registration number */

            $registerNo = generateRegisterNo(
                $pdo,
                'decision'
            );


            /* Insert decision information */

            $stmt = $pdo->prepare("
                INSERT INTO decision_letters (

                    register_no,
                    file_no,
                    decision_date,
                    summary,
                    decision_maker,

                    first_party_name,
                    first_party_father_name,
                    first_party_province,
                    first_party_district,

                    second_party_name,
                    second_party_father_name,
                    second_party_province,
                    second_party_district,

                    created_by

                ) VALUES (
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?
                )
            ");

            $stmt->execute([

                $registerNo,

                decisionNullable($form['file_no']),

                $form['decision_date'],

                $form['summary'],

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

                $adminId

            ]);


            /* Get new decision ID */

            $decisionId = $pdo->lastInsertId();


            /* Save image and PDF */

            saveDecisionAttachments(
                $pdo,
                $decisionId,
                $attachments,
                $savedPaths
            );


            /* =================================
               AUDIT LOG
            ================================= */

            $auditStmt = $pdo->prepare("
                INSERT INTO audit_logs (
                    user_id,
                    action,
                    module,
                    record_id,
                    description,
                    ip_address
                ) VALUES (?, ?, ?, ?, ?, ?)
            ");

            $auditStmt->execute([

                $adminId,

                'create',

                'decision',

                $decisionId,

                'Decision registered: ' . $registerNo,

                $_SERVER['REMOTE_ADDR'] ?? null

            ]);


            /* Commit transaction */

            $pdo->commit();


        } catch (Throwable $e) {

            /* Roll back database changes */

            if ($pdo->inTransaction()) {

                $pdo->rollBack();
            }


            /* Remove newly uploaded files */

            foreach ($savedPaths as $path) {

                if (is_file($path)) {

                    if (!unlink($path)) {
                        error_log(
                            'Decision file cleanup failed.'
                        );
                    }
                }
            }


            /* Log technical error */

            error_log(
                'Decision registration failed: '
                . $e->getMessage()
            );


            /* User-friendly error */

            $errors[] =
                'د فیصلې د ثبتولو پر مهال ستونزه رامنځته شوه.';
        }


        /* Redirect after successful commit */

        if (empty($errors)) {

            $_SESSION['decision_success'] =
                'فیصله په بریالیتوب سره ثبت شوه. د ثبت ګڼه: '
                . $registerNo;

            header(
                'Location: '
                . BASE_URL
                . '/admin/decisions/index.php'
            );

            exit;
        }
    }
}

?>

<?php require_once '../../includes/header.php'; ?>

<div class="decision-page module-decisions" dir="rtl">

    <!-- Page Header -->

    <div class="decision-page-header">

        <div class="decision-heading">

            <div class="decision-heading-icon">
                <i class="fa-solid fa-scale-balanced"></i>
            </div>

            <div>
                <h1>د نوې فیصلې ثبتول</h1>
                <p>د فیصلې او دواړو طرفونو معلومات ثبت کړئ</p>
            </div>

        </div>

        <a href="index.php" class="decision-back-btn">
            <i class="fa-solid fa-arrow-right"></i>
            بېرته ستنېدل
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

            <div class="decision-card-body">

                <div class="decision-grid decision-grid-two">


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
                        class="decision-submit-btn">

                    <i class="fa-solid fa-floppy-disk"></i>

                    <span>فیصله ثبتول</span>

                </button>

                <a href="index.php"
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
