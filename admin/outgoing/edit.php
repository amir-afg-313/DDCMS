<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();

$page_title = "د صادره مکتوب اصلاح";

$errors = [];

$id = filter_var(
    $_GET['id'] ?? '',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$id) {

    header('Location: index.php');
    exit;
}

// Load existing letter

$stmt = $pdo->prepare("
    SELECT *
    FROM outgoing_letters
    WHERE id = ?
    AND deleted_at IS NULL
");

$stmt->execute([$id]);

$letter = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$letter) {

    http_response_code(404);
    exit('مکتوب پیدا نه شو.');
}

// Load organizations

$organizations = $pdo->query("
    SELECT id, organization_name
    FROM organizations
    WHERE is_active = 1
    AND correspondence_direction IN (
        'outgoing', 'both'
    )
    ORDER BY organization_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Load recipients

$stmt = $pdo->prepare("
    SELECT *
    FROM outgoing_recipients
    WHERE outgoing_id = ?
    ORDER BY id ASC
");

$stmt->execute([$id]);

$existingRecipients =
    $stmt->fetchAll(PDO::FETCH_ASSOC);

// Load attachments

$stmt = $pdo->prepare("
    SELECT
        id,
        outgoing_recipient_id,
        file_name,
        mime_type,
        file_size
    FROM document_attachments
    WHERE outgoing_id = ?
");

$stmt->execute([$id]);

$attachments =
    $stmt->fetchAll(PDO::FETCH_ASSOC);

$attachmentGroups = [];

foreach ($attachments as $file) {

    $attachmentGroups[
        $file['outgoing_recipient_id'] ?? 0
    ][] = $file;
}

foreach ($existingRecipients as &$recipient) {

    $recipient['attachments'] =
        $attachmentGroups[$recipient['id']] ?? [];
}

unset($recipient);

function editEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function editValidDate(string $date): bool
{
    $d = DateTime::createFromFormat(
        '!Y-m-d',
        $date
    );

    return $d && $d->format('Y-m-d') === $date;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken(
        $_POST['csrf_token'] ?? ''
    )) {

        $errors[] = 'امنیتي ټوکن ناسم دی.';
    }

    $outgoingNo = cleanInput(
        $_POST['outgoing_no'] ?? ''
    );

    $fileNo = cleanInput(
        $_POST['file_no'] ?? ''
    );

    $subject = cleanInput(
        $_POST['subject'] ?? ''
    );

    $letterDate = cleanInput(
        $_POST['letter_date'] ?? ''
    );

    $registrationDate = cleanInput(
        $_POST['registration_date'] ?? ''
    );

    $urgency = cleanInput(
        $_POST['urgency'] ?? ''
    );

    $confidentiality = cleanInput(
        $_POST['confidentiality'] ?? ''
    );

    $description = cleanInput(
        $_POST['description'] ?? ''
    );

    $approverName = cleanInput(
        $_POST['approver_name'] ?? ''
    );

    $pageCount = filter_var(
        $_POST['page_count'] ?? '',
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 1,
                'max_range' => 65535
            ]
        ]
    );

    if ($outgoingNo === '') {
        $errors[] = 'د صادرې ګڼه لازمي ده.';
    }

    if ($subject === '') {
        $errors[] = 'د مکتوب موضوع لازمي ده.';
    }

    if (
        mb_strlen($outgoingNo) > 50 ||
        mb_strlen($fileNo) > 100 ||
        mb_strlen($subject) > 500 ||
        mb_strlen($approverName) > 200 ||
        strlen($description) > 65535
    ) {
        $errors[] = 'معلومات له ټاکلي حد څخه اوږده دي.';
    }

    if (!editValidDate($registrationDate)) {
        $errors[] = 'د ثبت نېټه ناسمه ده.';
    }

    if (
        $letterDate !== '' &&
        !editValidDate($letterDate)
    ) {
        $errors[] = 'د مکتوب نېټه ناسمه ده.';
    }

    if (!in_array(
        $urgency,
        ['normal', 'urgent'],
        true
    )) {
        $errors[] = 'عاجلیت ناسم دی.';
    }

    if (!in_array(
        $confidentiality,
        ['secret', 'highly_secret'],
        true
    )) {
        $errors[] = 'محرمیت ناسم دی.';
    }

    if ($pageCount === false) {
        $errors[] = 'د پاڼو شمېر ناسم دی.';
    }

    $rawRecipients = $_POST['recipients'] ?? [];

    $validatedRecipients = [];

    try {

        $validatedRecipients =
            validateOutgoingRecipients(
                $pdo,
                $rawRecipients
            );

    } catch (RuntimeException | TypeError $e) {

        $errors[] = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'د ادارو معلومات ناسم دي.';
    }
    if (empty($errors)) {

        $savedPaths = [];
        $oldPaths = [];
        $committed = false;

        try {

            $pdo->beginTransaction();

            // Lock the original document

            $lock = $pdo->prepare("
                SELECT id
                FROM outgoing_letters
                WHERE id = ?
                AND deleted_at IS NULL
                FOR UPDATE
            ");

            $lock->execute([$id]);

            if (!$lock->fetchColumn()) {

                throw new RuntimeException(
                    'مکتوب نور موجود نه دی.'
                );
            }

            // Lock existing recipients

            $lock = $pdo->prepare("
                SELECT id, organization_id
                FROM outgoing_recipients
                WHERE outgoing_id = ?
                FOR UPDATE
            ");

            $lock->execute([$id]);

            $currentRecipients = [];

            foreach ($lock->fetchAll() as $row) {

                $currentRecipients[
                    (string) $row['id']
                ] = $row;
            }

            // Verify submitted recipient IDs

            $submittedRows = array_values(
                $rawRecipients
            );

            $submittedIds = [];

            foreach (
                $validatedRecipients as $index => &$recipient
            ) {

                $recipientId = cleanInput(
                    $submittedRows[$index]['id'] ?? ''
                );

                if ($recipientId !== '') {

                    if (
                        !isset(
                            $currentRecipients[$recipientId]
                        ) ||
                        isset(
                            $submittedIds[$recipientId]
                        )
                    ) {

                        throw new RuntimeException(
                            'د ترلاسه کوونکي ګڼه ناسمه ده.'
                        );
                    }

                    $submittedIds[$recipientId] = true;

                    // Preserve organization identity
                    // for existing recipient records.

                    if (
                        (string) $currentRecipients[
                            $recipientId
                        ]['organization_id']
                        !==
                        (string) $recipient['organization_id']
                    ) {

                        throw new RuntimeException(
                            'د پخوانۍ ادارې نوم نه شي بدلېدای.'
                        );
                    }
                }

                $recipient['id'] = $recipientId;
            }

            unset($recipient);

            // Prevent accidental recipient removal

            if (
                count($submittedIds) !==
                count($currentRecipients)
            ) {

                throw new RuntimeException(
                    'پخوانۍ اداره نه شي حذف کېدای.'
                );
            }

            // Update main document

            $stmt = $pdo->prepare("
                UPDATE outgoing_letters
                SET
                    outgoing_no = ?,
                    file_no = ?,
                    subject = ?,
                    letter_date = ?,
                    registration_date = ?,
                    urgency = ?,
                    confidentiality = ?,
                    page_count = ?,
                    description = ?,
                    approver_name = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $outgoingNo,
                $fileNo === '' ? null : $fileNo,
                $subject,
                $letterDate === '' ? null : $letterDate,
                $registrationDate,
                $urgency,
                $confidentiality,
                $pageCount,
                $description === '' ? null : $description,
                $approverName === '' ? null : $approverName,
                $id
            ]);

            // Update existing recipients

            $updateRecipient = $pdo->prepare("
                UPDATE outgoing_recipients
                SET
                    receipt_no = ?,
                    recipient_name = ?
                WHERE id = ?
                AND outgoing_id = ?
            ");

            foreach ($validatedRecipients as $recipient) {

                if ($recipient['id'] !== '') {

                    $updateRecipient->execute([
                        $recipient['receipt_no'],

                        $recipient['recipient_name'] === ''
                            ? null
                            : $recipient['recipient_name'],

                        $recipient['id'],
                        $id
                    ]);

                    updateRecipientAttachments(
                        $pdo,
                        (string) $id,
                        $recipient['id'],
                        $recipient['files'],
                        $savedPaths,
                        $oldPaths
                    );

                } else {

                    // Insert newly added recipient

                    saveOutgoingRecipients(
                        $pdo,
                        (string) $id,
                        [$recipient],
                        $savedPaths
                    );
                }
            }

            // Audit log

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
                $_SESSION['admin_id'],
                'update',
                'outgoing',
                $id,
                'Outgoing letter updated: '
                    . $letter['register_no'],
                $_SERVER['REMOTE_ADDR'] ?? null
            ]);

            $pdo->commit();

            $committed = true;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();
            }

            foreach ($savedPaths as $path) {

                if (is_file($path)) {

                    if (!unlink($path)) {

                        error_log(
                            'New attachment cleanup failed.'
                        );
                    }
                }
            }

            error_log($e->getMessage());

            $errors[] =
                'د مکتوب اصلاح ناکامه شوه. بیا هڅه وکړئ.';
        }

        if ($committed) {

            try {

                removeReplacedOutgoingFiles(
                    $pdo,
                    $oldPaths
                );

            } catch (Throwable $e) {

                error_log($e->getMessage());
            }

            $_SESSION['success'] =
                'مکتوب په بریالیتوب سره اصلاح شو.';

            header(
                'Location: view.php?id=' . $id
            );

            exit;
        }
    }
}

require_once BASE_PATH . '/includes/header.php';

?>

<div class="document-form-card">

    <div class="form-heading">
       <h1>د صادره مکتوب اصلاح</h1>

<p>
    د ثبت شوي مکتوب معلومات او اړوند اسناد اصلاح کړئ.
</p>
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
    <form method="POST"
      action="edit.php?id=<?= (int) $id ?>"
      enctype="multipart/form-data">

    <input type="hidden"
           name="csrf_token"
           value="<?= editEscape(csrfToken()) ?>">
        <div class="document-form-grid">

            <div class="form-group">

    <label>د ثبت ګڼه 🔒</label>

    <input type="text"
           class="edit-readonly"
           value="<?= editEscape(
               $letter['register_no']
           ) ?>"
           readonly>

    <small>
        د ثبت ګڼه د اصلاح وړ نه ده.
    </small>

</div>

            <div class="form-group">
                <label for="outgoing_no">د صادرې ګڼه</label>
               <input type="text"
       name="outgoing_no"
       maxlength="50"
       value="<?= editEscape(
           $_POST['outgoing_no']
           ?? $letter['outgoing_no']
       ) ?>"
       required>
            </div>

            <div class="form-group">
                <label for="file_no">د دوسیې ګڼه</label>
                <input type="text"
       name="file_no"
       value="<?= editEscape(
           $_POST['file_no']
           ?? $letter['file_no']
       ) ?>">
            </div>

            <div class="form-group full-width">
                <label for="subject">د مکتوب موضوع</label>
                <input type="text"
       name="subject"
       maxlength="500"
       value="<?= editEscape(
           $_POST['subject']
           ?? $letter['subject']
       ) ?>"
       required>
            </div>


            <div class="form-group">
                <label for="letter_date">د مکتوب نېټه</label>
                <input type="date"
       name="letter_date"
       value="<?= editEscape(
           $_POST['letter_date']
           ?? $letter['letter_date']
       ) ?>">
            </div>

            <div class="form-group">
                <label for="registration_date">د ثبت نېټه</label>
                <input type="date"
       name="registration_date"
       value="<?= editEscape(
           $_POST['registration_date']
           ?? $letter['registration_date']
       ) ?>"
       required>
            </div>

            <div class="form-group">
                <label for="urgency">عاجلیت</label>

               <select name="urgency">

    <?php
    $currentUrgency =
        $_POST['urgency'] ?? $letter['urgency'];
    ?>

    <option value="normal"
        <?= $currentUrgency === 'normal'
            ? 'selected' : '' ?>>

        عادي

    </option>

    <option value="urgent"
        <?= $currentUrgency === 'urgent'
            ? 'selected' : '' ?>>

        عاجل

    </option>

</select>
            </div>

            <div class="form-group">
                <label for="confidentiality">محرمیت</label>

                <select name="confidentiality">

    <?php
    $currentConfidentiality =
        $_POST['confidentiality']
        ?? $letter['confidentiality'];
    ?>

    <option value="secret"
        <?= $currentConfidentiality === 'secret'
            ? 'selected' : '' ?>>

        محرم

    </option>

    <option value="highly_secret"
        <?= $currentConfidentiality === 'highly_secret'
            ? 'selected' : '' ?>>

        ډېر محرم

    </option>

</select>
            </div>

            <div class="form-group">
                <label for="page_count">د پاڼو شمېر</label>
                <input type="number"
       name="page_count"
       min="1"
       max="65535"
       value="<?= editEscape(
           $_POST['page_count']
           ?? $letter['page_count']
       ) ?>"
       required>
            </div>

            <div class="form-group">
                <label for="approver_name">تأیید کوونکی</label>
              <input type="text"
       name="approver_name"
       maxlength="200"
       value="<?= editEscape(
           $_POST['approver_name']
           ?? $letter['approver_name']
       ) ?>">
            </div>

            <div class="form-group full-width">
                <label for="description">توضیحات</label>

                <textarea name="description"
          rows="5"><?= editEscape(
    $_POST['description']
    ?? $letter['description']
) ?></textarea>
            </div>
    <div class="edit-form-actions">

    <button type="submit"
            class="edit-save-btn">

        بدلونونه ثبت کړئ

    </button>

    <a href="view.php?id=<?= (int) $id ?>"
       class="edit-cancel-btn">

        لغوه کول

    </a>

</div>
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

        <span class="add-recipient-icon">+</span>

        <strong>بله اداره اضافه کړئ</strong>

        <small>
            د نوې ترلاسه کوونکې ادارې ثبت
        </small>

    </button>

</div>

</div>


<template id="recipientTemplate">

    <div class="recipient-card">
    <!-- #region 
     -->
    <input type="hidden"
       name="recipients[__KEY__][id]"
       class="recipient-record-id"
       value="">
        <div class="recipient-header">

    <div class="recipient-heading-icon">
        🏢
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

            <span class="toggle-arrow">⌃</span>

        </button>

        <button type="button"
                class="remove-recipient"
                title="اداره حذف کړئ">

            ×

        </button>

    </div>

</div>

       <div class="document-form-grid recipient-body">

            <!-- Organization -->

            <div class="form-group">

                <label>ترلاسه کوونکې اداره *</label>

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

                <label>ترلاسه کوونکی</label>

                <input type="text"
                       name="recipients[__KEY__][recipient_name]"
                       maxlength="200">

            </div>


            <!-- Image -->

            <div class="form-group">

                <label>د مکتوب عکس</label>
            <div class="existing-recipient-image"></div>
                <input type="file"
                       name="recipient_image[__KEY__]"
                       class="recipient-image"
                       accept="image/jpeg,image/png">

                <div class="image-preview"></div>

            </div>


            <!-- PDF -->

            <div class="form-group">

                <label>د مکتوب PDF فایل</label>
            <div class="existing-recipient-pdf"></div>
                <input type="file"
                       name="recipient_pdf[__KEY__]"
                       class="recipient-pdf"
                       accept="application/pdf,.pdf">

                <div class="pdf-preview"></div>

            </div>

        </div>

    </div>

</template>
<script type="application/json"
        id="existingRecipientsData">

<?= json_encode(
    $existingRecipients,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_INVALID_UTF8_SUBSTITUTE
) ?>

</script>
            <div class="form-group">
                <label>ثبت کوونکی</label>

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