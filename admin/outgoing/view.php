<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
$success = $_SESSION['success'] ?? '';

unset($_SESSION['success']);
$page_title = "د صادره مکتوب کتنه";

// Escape HTML output

function viewEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// Display empty values

function viewValue($value): string
{
    return $value === null || $value === ''
        ? '—'
        : viewEscape($value);
}

// Validate document ID

$id = filter_var(
    $_GET['id'] ?? '',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$id) {

    header('Location: index.php');
    exit;
}

// Get document information

$stmt = $pdo->prepare("
    SELECT
        ol.*,
        u.full_name AS registrar_name

    FROM outgoing_letters ol

    LEFT JOIN users u
        ON u.id = ol.created_by

    WHERE ol.id = ?

    LIMIT 1
");

$stmt->execute([$id]);

$letter = $stmt->fetch();

if (!$letter) {

    http_response_code(404);

    exit('مکتوب پیدا نه شو.');
}
$isArchived = $letter['deleted_at'] !== null;
// Get all recipients

$stmt = $pdo->prepare("
    SELECT
        r.*,
        o.organization_name

    FROM outgoing_recipients r

    LEFT JOIN organizations o
        ON o.id = r.organization_id

    WHERE r.outgoing_id = ?

    ORDER BY r.id ASC
");

$stmt->execute([$id]);

$recipients = $stmt->fetchAll();

// Get all attachments

$stmt = $pdo->prepare("
    SELECT
        id,
        outgoing_recipient_id,
        file_name,
        mime_type,
        file_size,
        uploaded_at

    FROM document_attachments

    WHERE outgoing_id = ?

    ORDER BY id ASC
");

$stmt->execute([$id]);

$attachments = $stmt->fetchAll();

// Group attachments by recipient

$recipientAttachments = [];

foreach ($attachments as $attachment) {

    $key = $attachment['outgoing_recipient_id'] ?? 0;

    $recipientAttachments[$key][] = $attachment;
}

// Format file size

function formatDocumentSize($bytes): string
{
    if ($bytes >= 1048576) {

        return number_format(
            $bytes / 1048576,
            2
        ) . ' MB';
    }

    return number_format(
        $bytes / 1024,
        2
    ) . ' KB';
}

// Document labels

$urgencyLabel = $letter['urgency'] === 'urgent'
    ? 'عاجل'
    : 'عادي';

$confidentialityLabel =
    $letter['confidentiality'] === 'highly_secret'
        ? 'ډېر محرم'
        : 'محرم';

require_once BASE_PATH . '/includes/header.php';

?>
<div class="document-view-page" dir="rtl">

<?php if ($success !== ''): ?>

    <div class="document-alert alert-success">

        <?= viewEscape($success) ?>

    </div>

<?php endif; ?>
<?php if ($isArchived): ?>

    <div class="archive-view-notice">

        <strong>دا مکتوب ارشیف شوی دی.</strong>

        <p>

            د ارشیف نېټه:

            <?= viewEscape($letter['deleted_at']) ?>

        </p>

        <span>

            د اصلاح لپاره لومړی مکتوب بېرته فعال کړئ.

        </span>

    </div>

<?php endif; ?>
    <!-- Page Header -->

    <div class="dv-page-header">

        <div>

            <div class="dv-breadcrumb">

                <a href="index.php">
                    صادره مکتوبونه  <i class="fa-solid fa-paper-plane"></i>
                </a>

                <span>/</span>

                <span>د مکتوب کتنه</span>

            </div>

            <h1>د صادره مکتوب بشپړ معلومات</h1>

            <p>
                د مکتوب معلومات او اړوند اسناد
            </p>

        </div>

        <div class="dv-header-actions">

          <a href="<?= $isArchived
    ? 'archived.php'
    : 'index.php' ?>"

   class="dv-btn dv-btn-light">

    بېرته لېست ته

</a>
            <?php if (!$isArchived): ?>

    <a href="edit.php?id=<?= (int) $id ?>"
       class="dv-btn dv-btn-view">

        مکتوب اصلاح کړئ

    </a>

<?php endif; ?>

        </div>

    </div>


    <!-- Main Document Information -->

    <div class="dv-card">

        <div class="dv-document-heading">

            <div class="dv-document-icon">

                <i class="fa-solid fa-paper-plane"></i>

            </div>

            <div class="dv-document-title">

                <span>د مکتوب موضوع</span>

                <h2>
                    <?= viewEscape($letter['subject']) ?>
                </h2>

            </div>

            <span class="dv-status
                <?= $letter['urgency'] === 'urgent'
                    ? 'dv-urgent'
                    : 'dv-normal' ?>">

                <?= $urgencyLabel ?>

            </span>

        </div>


        <div class="dv-information-grid">

            <?php

            $fields = [

                'د ثبت ګڼه' =>
                    $letter['register_no'],

                'د صادرې ګڼه' =>
                    $letter['outgoing_no'],

                'د دوسیې ګڼه' =>
                    $letter['file_no'],

                'د مکتوب نېټه' =>
                    $letter['letter_date'],

                'د ثبت نېټه' =>
                    $letter['registration_date'],

                'عاجلیت' =>
                    $urgencyLabel,

                'محرمیت' =>
                    $confidentialityLabel,

                'د پاڼو شمېر' =>
                    $letter['page_count'],

                'تأیید کوونکی' =>
                    $letter['approver_name'],

                'ثبت کوونکی' =>
                    $letter['registrar_name'],

                'د ترلاسه کوونکو شمېر' =>
                    count($recipients),

                'د فایلونو شمېر' =>
                    count($attachments)

            ];

            foreach ($fields as $label => $value):

            ?>

                <div class="dv-info-item">

                    <span class="dv-info-label">

                        <?= viewEscape($label) ?>

                    </span>

                    <strong>

                        <?= viewValue($value) ?>

                    </strong>

                </div>

            <?php endforeach; ?>

        </div>


        <!-- Description -->

        <div class="dv-description">

            <h3>د مکتوب تشریحات</h3>

            <p>

                <?= nl2br(viewValue(
                    $letter['description']
                )) ?>

            </p>

        </div>

    </div>


    <!-- Recipients Section -->

    <div class="dv-section-heading">

        <div>

            <h2>ترلاسه کوونکې ادارې</h2>

            <p>
                د هرې ادارې د رسید ګڼه او مستقل اسناد
            </p>

        </div>

        <span class="dv-counter">

            <?= count($recipients) ?> ادارې

        </span>

    </div>


    <?php if (empty($recipients)): ?>

        <div class="dv-card dv-empty">

            ترلاسه کوونکې اداره نه ده ثبت شوې.

        </div>

    <?php endif; ?>


    <?php foreach ($recipients as $index => $recipient): ?>

        <?php

        $files = $recipientAttachments[
            $recipient['id']
        ] ?? [];

        ?>

        <div class="dv-recipient-card">

            <!-- Recipient Header -->

            <div class="dv-recipient-header">

                <div class="dv-recipient-icon">

                    <i class="fa-solid fa-building"></i>

                </div>

                <div class="dv-recipient-title">

                    <small>

                        ترلاسه کوونکې اداره
                        <?= $index + 1 ?>

                    </small>

                    <h3>

                        <?= viewValue(
                            $recipient['organization_name']
                        ) ?>

                    </h3>

                </div>

                <span class="dv-counter">

                    <?= count($files) ?> فایلونه

                </span>

            </div>


            <!-- Recipient Information -->

            <div class="dv-recipient-information">

                <div class="dv-info-item">

                    <span class="dv-info-label">

                        د رسید ګڼه

                    </span>

                    <strong class="dv-receipt-number">

                        <?= viewValue(
                            $recipient['receipt_no']
                        ) ?>

                    </strong>

                </div>

                <div class="dv-info-item">

                    <span class="dv-info-label">

                        ترلاسه کوونکی

                    </span>

                    <strong>

                        <?= viewValue(
                            $recipient['recipient_name']
                        ) ?>

                    </strong>

                </div>

            </div>


            <!-- Attachments -->

            <div class="dv-attachments-section">

                <h4>دمکتوب اړوند فایلونه <i class="fa-solid fa-paperclip"></i></h4>

                <?php if (empty($files)): ?>

                    <div class="dv-empty-files">

                        د دې ادارې لپاره فایل نشته.

                    </div>

                <?php else: ?>

                    <div class="dv-attachments-grid">

                        <?php foreach ($files as $file): ?>

                            <?php

                            $fileUrl =
                                'attachment.php?id='
                                . (int) $file['id'];

                            $isImage = in_array(
                                $file['mime_type'],
                                ['image/jpeg', 'image/png'],
                                true
                            );

                            ?>

                            <div class="dv-file-card">

                                <?php if ($isImage): ?>

                                    <a href="<?= viewEscape($fileUrl) ?>"
                                       target="_blank"
                                       rel="noopener noreferrer"
                                       class="dv-image-container">

                                        <img
                                            src="<?= viewEscape($fileUrl) ?>"
                                            alt="د مکتوب عکس"
                                            loading="lazy">

                                    </a>

                                <?php else: ?>

                                    <div class="dv-pdf-container">

                                        <div class="dv-pdf-icon">

                                            PDF

                                        </div>

                                        <span>PDF سند</span>

                                    </div>

                                <?php endif; ?>


                                <div class="dv-file-information">

                                    <strong>

                                        <?= viewEscape(
                                            $file['file_name']
                                        ) ?>

                                    </strong>

                                    <small>

                                        <?= formatDocumentSize(
                                            $file['file_size']
                                        ) ?>

                                    </small>

                                </div>


                                <div class="dv-file-actions">

                                    <a
                                        href="<?= viewEscape($fileUrl) ?>"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="dv-btn dv-btn-view">

                                        کتنه

                                    </a>

                                    <a
                                        href="<?= viewEscape(
                                            $fileUrl . '&download=1'
                                        ) ?>"
                                        class="dv-btn dv-btn-download">

                                        ډاونلوډ

                                    </a>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </div>

        </div>

    <?php endforeach; ?>


    <!-- Legacy Attachments -->

    <?php if (!empty($recipientAttachments[0])): ?>

        <div class="dv-card">

            <h3>پخواني بې‌ارتباطه فایلونه</h3>

            <?php foreach ($recipientAttachments[0] as $file): ?>

                <div class="dv-legacy-file">

                    <span>

                        <?= viewEscape($file['file_name']) ?>

                    </span>

                    <a
                        href="attachment.php?id=<?= (int) $file['id'] ?>"
                        target="_blank"
                        rel="noopener noreferrer">

                        کتنه

                    </a>

                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>


    <!-- System Information -->

    <div class="dv-system-footer">

        <span>

            🔒 خوندي اداري سند

        </span>

        <span>

            وروستۍ اصلاح:

            <?= viewValue($letter['updated_at']) ?>

        </span>

    </div>

</div>

<?php

require_once BASE_PATH . '/includes/footer.php';

?>