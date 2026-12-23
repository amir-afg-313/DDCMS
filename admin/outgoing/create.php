<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();

$page_title = "د نوي صادره مکتوب ثبت";

$errors = [];

$success = $_SESSION['success'] ?? '';
unset($_SESSION['success']);


// Get active organizations

$organizations = $pdo->query("
    SELECT id, organization_name
    FROM organizations
    WHERE is_active = 1
    AND correspondence_direction IN (
        'outgoing', 'both'
    )
    ORDER BY organization_name ASC
")->fetchAll(PDO::FETCH_ASSOC);


// Handle form submission
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    empty($_POST) &&
    empty($_FILES) &&
    !empty($_SERVER['CONTENT_LENGTH'])
) {
    $errors[] = "د فورم یا فایلونو ټول حجم له ټاکلي حد څخه زیات دی.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF validation

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {

        $errors[] = "امنیتي ستونزه رامنځته شوه. صفحه تازه کړئ.";
    }


    // Get form data

    $outgoingNo = cleanInput($_POST['outgoing_no'] ?? '');
    
    $fileNo = cleanInput($_POST['file_no'] ?? '');
    $subject = cleanInput($_POST['subject'] ?? '');

    $letterDate = cleanInput($_POST['letter_date'] ?? '');
    $registrationDate = cleanInput($_POST['registration_date'] ?? '');

    $urgency = cleanInput($_POST['urgency'] ?? '');
    $confidentiality = cleanInput($_POST['confidentiality'] ?? '');

    $pageCount = filter_var(
        $_POST['page_count'] ?? '',
        FILTER_VALIDATE_INT
    );

    $description = cleanInput($_POST['description'] ?? '');
    $approverName = cleanInput($_POST['approver_name'] ?? '');

    $createdBy = (int) $_SESSION['admin_id'];


    // Required fields validation

    if ($outgoingNo === '') {
        $errors[] = "د صادرې ګڼه داخل کړئ.";
    }

    if ($subject === '') {
        $errors[] = "د مکتوب موضوع داخل کړئ.";
    }

    if ($registrationDate === '') {
        $errors[] = "د ثبت نېټه انتخاب کړئ.";
    }


    // Maximum length validation

    $fields = [
        [$outgoingNo, 50, 'د صادرې ګڼه'],
       
        [$fileNo, 100, 'د دوسیې ګڼه'],
        [$subject, 500, 'موضوع'],

        [$approverName, 200, 'تأیید کوونکی']
    ];

    foreach ($fields as [$value, $limit, $label]) {

        if (mb_strlen($value, 'UTF-8') > $limit) {

            $errors[] = $label . " له ټاکلي حد څخه اوږد دی.";
        }
    }


    // Date validation

    foreach ([$letterDate, $registrationDate] as $date) {

        if ($date !== '') {

            $parsed = DateTime::createFromFormat('!Y-m-d', $date);

            if (!$parsed || $parsed->format('Y-m-d') !== $date) {

                $errors[] = "داخل شوې نېټه ناسمه ده.";
            }
        }
    }


    // Urgency validation

    if (!in_array($urgency, ['normal', 'urgent'], true)) {

        $errors[] = "د عاجلیت ډول ناسم دی.";
    }


    // Confidentiality validation

    if (!in_array(
        $confidentiality,
        ['secret', 'highly_secret'],
        true
    )) {

        $errors[] = "د محرمیت ډول ناسم دی.";
    }


    // Page count validation

    if (
        $pageCount === false ||
        $pageCount < 1 ||
        $pageCount > 65535
    ) {

        $errors[] = "د پاڼو شمېر ناسم دی.";
    }


    // Validate document attachments

$validatedRecipients = [];

try {

    $validatedRecipients = validateOutgoingRecipients(
        $pdo,
        $_POST['recipients'] ?? []
    );

} catch (RuntimeException | TypeError $e) {

    $errors[] = $e instanceof RuntimeException
        ? $e->getMessage()
        : 'د ترلاسه کوونکو معلومات ناسم دي.';
}

    // Save document

    if (empty($errors)) {

    $savedPaths = [];

    try {

        $pdo->beginTransaction();
    

            // Generate automatic registration number

            $registerNo = generateRegisterNo(
                $pdo,
                'outgoing'
            );


            // Insert outgoing letter

           $sql = "INSERT INTO outgoing_letters (
    register_no,
    outgoing_no,
    file_no,
    subject,
    letter_date,
    registration_date,
    urgency,
    confidentiality,
    page_count,
    description,
    approver_name,
    created_by
) VALUES (
    :register_no,
    :outgoing_no,
    :file_no,
    :subject,
    :letter_date,
    :registration_date,
    :urgency,
    :confidentiality,
    :page_count,
    :description,
    :approver_name,
    :created_by
)";

          $stmt = $pdo->prepare($sql);

$stmt->execute([

    'register_no' => $registerNo,

    'outgoing_no' => $outgoingNo,

    'file_no' => $fileNo === '' ? null : $fileNo,

    'subject' => $subject,

    'letter_date' => $letterDate === ''
        ? null : $letterDate,

    'registration_date' => $registrationDate,

    'urgency' => $urgency,

    'confidentiality' => $confidentiality,

    'page_count' => $pageCount,

    'description' => $description === ''
        ? null : $description,

    'approver_name' => $approverName === ''
        ? null : $approverName,

    'created_by' => $createdBy

]);


            // Get inserted document ID

            $documentId = $pdo->lastInsertId();

   saveOutgoingRecipients(
    $pdo,
    $documentId,
    $validatedRecipients,
    $savedPaths
);
            // Save audit log

            $stmt = $pdo->prepare("
                INSERT INTO audit_logs (
                    user_id,
                    action,
                    module,
                    record_id,
                    description,
                    ip_address
                ) VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([

                $createdBy,
                'create',
                'outgoing',
                $documentId,
                'Outgoing letter registered: ' . $registerNo,
                $_SERVER['REMOTE_ADDR'] ?? null

            ]);


            // Confirm transaction

            $pdo->commit();


            // Success message

            $_SESSION['success'] =
                "مکتوب په بریالیتوب سره ثبت شو. د ثبت ګڼه: "
                . $registerNo;


            // Prevent duplicate submission on refresh
        

            header(
                "Location: " . BASE_URL .
                "/admin/outgoing/create.php"
            );

            exit;

        } catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    foreach ($savedPaths as $path) {

        if (is_file($path)) {

            if (!unlink($path)) {
                error_log('File cleanup failed: ' . $path);
            }
        }
    }

    error_log($e->getMessage());

    $errors[] = "مکتوب ثبت نه شو. مهرباني وکړئ بیا هڅه وکړئ.";
}

    }}
require_once BASE_PATH . '/includes/header.php';

?>

<div class="document-form-card">

    <div class="form-heading">
        <h2><i class="fa-solid fa-file-circle-plus"></i>  د نوي صادره مکتوب ثبت</h2>
        <p>د مکتوب اړوند معلومات په لاندې فورم کې داخل کړئ.</p>
    </div>
<?php if (!empty($success)): ?>

    <div class="document-alert alert-success">

        <span>✓</span>

        <?= htmlspecialchars($success) ?>

    </div>

<?php endif; ?>


<?php if (!empty($errors)): ?>

    <div class="document-alert alert-error">

        <?php foreach ($errors as $error): ?>

            <p><?= htmlspecialchars($error) ?></p>

        <?php endforeach; ?>

    </div>

<?php endif; ?>
    <form method="POST" enctype="multipart/form-data">
    <input type="hidden"
       name="csrf_token"
       value="<?= htmlspecialchars(csrfToken()) ?>">
        <div class="document-form-grid">

            <div class="form-group">
                <label for="outgoing_no"></label><i class="fa-solid fa-hashtag"></i>صادري ګڼه </label>
                <input type="text"
                       id="outgoing_no"
                       name="outgoing_no"
                       maxlength="50"
                       required>
            </div>

            <div class="form-group">
                <label for="file_no"></label><i class="fa-solid fa-folder"></i> د دوسیې ګڼه</label>
                <input type="text"
                       id="file_no"
                       name="file_no"
                       maxlength="100">
            </div>

            <div class="form-group full-width">
                <label for="subject"></label><i class="fa-solid fa-file-lines"></i>د مکتوب موضوع</label>
                <input type="text"
                       id="subject"
                       name="subject"
                       maxlength="500"
                       required>
            </div>


            <div class="form-group">
                <label for="letter_date"></label><i class="fa-solid fa-calendar-days"></i> د مکتوب نېټه</label>
                <input type="date"
                       id="letter_date"
                       name="letter_date">
            </div>

            <div class="form-group">
                <label for="registration_date"><i class="fa-solid fa-calendar-check"></i> د ثبت نېټه</label>
                <input type="date"
                       id="registration_date"
                       name="registration_date"
                       value="<?= date('Y-m-d') ?>"
                       required>
            </div>

            <div class="form-group">
                <label for="urgency"><i class="fa-solid fa-clock"></i>عاجلیت</label>

                <select name="urgency" id="urgency">
                    <option value="normal">عادي</option>
                    <option value="urgent">عاجل</option>
                </select>
            </div>

            <div class="form-group">
                <label for="confidentiality"><i class="fa-solid fa-shield-halved"></i>محرمیت</label>

                <select name="confidentiality"
                        id="confidentiality">

                    <option value="secret">محرم</option>
                    <option value="highly_secret">ډېر محرم</option>

                </select>
            </div>

            <div class="form-group">
                <label for="page_count"><i class="fa-solid fa-copy"></i>د پاڼو شمېر</label>
                <input type="number"
                       id="page_count"
                       name="page_count"
                       value="1"
                       min="1"
                       max="65535"
                       required>
            </div>

            <div class="form-group">
                <label for="approver_name"><i class="fa-solid fa-user-check"></i>تأیید کوونکی</label>
                <input type="text"
                       id="approver_name"
                       name="approver_name"
                       maxlength="200">
            </div>

            <div class="form-group full-width">
                <label for="description"><i class="fa-solid fa-align-right"></i>توضیحات</label>

                <textarea name="description"
                          id="description"
                          rows="5"
                          placeholder="د مکتوب اړوند توضیحات..."></textarea>
            </div>
<div class="form-group full-width">

    <div class="form-group full-width">

    <div class="recipients-header">

        <div>
            <h3>ترلاسه کوونکې ادارې</h3>

            <p class="recipient-description">
                د هرې ادارې معلومات او اړوند اسناد ثبت کړئ.
            </p>
        </div>

        <span id="recipientCounter"
              class="recipient-counter">
            ۱ اداره
        </span>

    </div>

    <div id="recipientsContainer"></div>

    <button type="button"
            id="addRecipient"
            class="add-recipient-modern">

        <span class="add-recipient-icon"><i class="fa-solid fa-circle-plus"></i></span>

        <strong>بله اداره اضافه کړئ</strong>

        <small>
            د نوې ترلاسه کوونکې ادارې ثبت
        </small>

    </button>

</div>

</div>


<template id="recipientTemplate">

    <div class="recipient-card">

        <div class="recipient-header">

    <div class="recipient-heading-icon">
        <i class="fa-solid fa-building"></i>
    </div>

    <div class="recipient-heading-info">

        <h4 class="recipient-title"></h4>

        <span class="recipient-summary">
            د ادارې معلومات داخل کړئ
        </span>

    </div>

    <div class="recipient-header-actions">

        <button type="button"
                class="toggle-recipient"
                aria-expanded="true"
                title="معلومات راټولول">

            <span class="toggle-arrow"><i class="fa-solid fa-chevron-up"></i></span>

        </button>

        <button type="button"
                class="remove-recipient"
                title="اداره حذف کړئ">

           <i class="fa-solid fa-circle-minus"></i>

        </button>

    </div>

</div>

       <div class="document-form-grid recipient-body">

            <!-- Organization -->

            <div class="form-group">

                <label>ترلاسه کونکی اداره *</label>

                <select
                    name="recipients[__KEY__][organization_id]"
                    required>

                    <option value="">
                        اداره انتخاب کړئ
                    </option>

                    <?php foreach ($organizations as $org): ?>

                        <option value="<?= (int) $org['id'] ?>">

                            <?= htmlspecialchars(
                                $org['organization_name'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- Receipt Number -->

            <div class="form-group">

                <label>د رسید ګڼه *</label>

                <input type="text"
                       name="recipients[__KEY__][receipt_no]"
                       maxlength="50"
                       required>

            </div>


            <!-- Recipient Name -->

            <div class="form-group full-width">

                <label>ترلاسه کونکي </label>

                <input type="text"
                       name="recipients[__KEY__][recipient_name]"
                       maxlength="200">

            </div>


            <!-- Image -->

            <div class="form-group">

                <label>دمکتوب عکس <i class="fa-solid fa-image"></i></label>

                <input type="file"
                       name="recipient_image[__KEY__]"
                       class="recipient-image"
                       accept="image/jpeg,image/png">

                <div class="image-preview"></div>

            </div>


            <!-- PDF -->

            <div class="form-group">

                <label>دمکتوب pdf فایل <i class="fa-solid fa-file-arrow-up"></i></label>

                <input type="file"
                       name="recipient_pdf[__KEY__]"
                       class="recipient-pdf"
                       accept="application/pdf,.pdf">

                <div class="pdf-preview"></div>

            </div>

        </div>

    </div>

</template>
            <div class="form-group">
                <label>ثبت کونکي <i class="fa-solid fa-user-pen"></i></label>

                <input type="text"
                       value="<?= htmlspecialchars($_SESSION['admin_name']) ?>"
                       readonly>
            </div>

        </div>

        <div class="form-actions">

            <button type="submit" class="btn-save">
                مکتوب ثبتول 
            </button>

            <a href="<?= BASE_URL ?>/admin/dashboard.php"
               class="btn-cancel">
                لغوه کول
            </a>

        </div>

    </form>

</div>

<?php require_once BASE_PATH . '/includes/footer.php'; ?>