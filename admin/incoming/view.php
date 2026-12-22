<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();

$page_title = 'د وارده مکتوب بشپړ معلومات';


// Escape output

function incomingViewEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}


// Display empty values

function incomingViewValue($value): string
{
    if ($value === null || trim((string) $value) === '') {
        return '—';
    }

    return incomingViewEscape($value);
}


// Format attachment size

function incomingFileSize(int $bytes): string
{
    if ($bytes >= 1048576) {

        return number_format(
            $bytes / 1048576,
            2
        ) . ' MB';
    }

    if ($bytes >= 1024) {

        return number_format(
            $bytes / 1024,
            1
        ) . ' KB';
    }

    return $bytes . ' B';
}


// Validate document ID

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


// Retrieve incoming letter

$stmt = $pdo->prepare("
    SELECT

        il.*,

        o.organization_name,

        u.full_name AS registrar_name,

        au.full_name AS archived_by_name

    FROM incoming_letters il

    LEFT JOIN organizations o
        ON o.id = il.organization_id

    LEFT JOIN users u
        ON u.id = il.created_by

    LEFT JOIN users au
        ON au.id = il.deleted_by

    WHERE il.id = ?

    LIMIT 1
");

$stmt->execute([$id]);

$letter = $stmt->fetch(PDO::FETCH_ASSOC);


// Check if letter exists

if (!$letter) {

    http_response_code(404);

    exit('مکتوب پیدا نه شو.');
}


// Retrieve attachments

$stmt = $pdo->prepare("
    SELECT

        id,

        file_name,

        mime_type,

        file_size,

        uploaded_at

    FROM document_attachments

    WHERE incoming_id = ?

    ORDER BY id ASC
");

$stmt->execute([$id]);

$attachments = $stmt->fetchAll(PDO::FETCH_ASSOC);


// Count attachments

$imageCount = 0;
$pdfCount = 0;

foreach ($attachments as $attachment) {

    if (in_array(
        $attachment['mime_type'],
        ['image/jpeg', 'image/png'],
        true
    )) {

        $imageCount++;
    }

    if (
        $attachment['mime_type']
        === 'application/pdf'
    ) {

        $pdfCount++;
    }
}


// Document status

$isArchived = $letter['deleted_at'] !== null;

$isUrgent = $letter['urgency'] === 'urgent';

$isHighlySecret =
    $letter['confidentiality'] === 'highly_secret';


// Flash message

$success = $_SESSION['incoming_success'] ?? '';

unset($_SESSION['incoming_success']);


// Shared header

require_once __DIR__ . '/../../includes/header.php';

?>
<div class="incoming-view-page" dir="rtl">

    <!-- Page header -->

    <div class="iv-page-header">

        <div>

            <h1>د وارده مکتوب بشپړ معلومات</h1>

            <p>

                د ثبت ګڼه:

                <?= incomingViewValue(
                    $letter['register_no']
                ) ?>

            </p>

        </div>

        <div class="iv-header-actions">
            <!-- #region 
             
            -->
        <?php if (!$isArchived): ?>

    <a
        href="print.php?mode=single&amp;id=<?= (int) $letter['id'] ?>"
        target="_blank"
        rel="noopener noreferrer"
        class="iv-btn incoming-single-print-btn">

        <i class="fas fa-print"></i>

        مکتوب چاپول

    </a>

<?php endif; ?>
     
            <?php if (!$isArchived): ?>

    <a href="edit.php?id=<?= (int) $letter['id'] ?>"
       class="iv-btn iv-edit-btn">

        <i class="fas fa-edit"></i>

        د مکتوب سمون

    </a>
    <?php if ($isArchived): ?>

    <form
        method="POST"
        action="restore.php"
        class="archive-action-form"
        data-confirm-action="restore"
        data-document="<?= incomingViewEscape(
            $letter['subject']
        ) ?>">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= incomingViewEscape(
                csrfToken()
            ) ?>">

        <input
            type="hidden"
            name="id"
            value="<?= (int) $letter['id'] ?>">

        <button
            type="submit"
            class="iv-btn incoming-restore-btn">

            <i class="fas fa-undo"></i>

            بېرته فعالول

        </button>

    </form>

<?php else: ?>

    <form
        method="POST"
        action="archive.php"
        class="archive-action-form"
        data-confirm-action="archive"
        data-document="<?= incomingViewEscape(
            $letter['subject']
        ) ?>">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= incomingViewEscape(
                csrfToken()
            ) ?>">

        <input
            type="hidden"
            name="id"
            value="<?= (int) $letter['id'] ?>">

        <button
            type="submit"
            class="iv-btn incoming-archive-btn">

            <i class="fas fa-archive"></i>

            مکتوب ارشیف کول

        </button>

    </form>

<?php endif; ?>

<?php endif; ?>
            <a
    href="<?= $isArchived
        ? 'archived.php'
        : 'index.php' ?>"

    class="iv-btn iv-back-btn">

    <i class="fas fa-arrow-right"></i>

    بېرته لېست ته

</a>

        </div>

    </div>


    <!-- Success message -->

    <?php if ($success !== ''): ?>

        <div class="incoming-alert incoming-success">

            <?= incomingViewEscape($success) ?>

        </div>

    <?php endif; ?>


    <!-- Archive notice -->

    <?php if ($isArchived): ?>

        <div class="iv-archive-notice">

            <i class="fas fa-archive"></i>

            دا مکتوب ارشیف شوی دی.

            <span>

                <?= incomingViewValue(
                    $letter['deleted_at']
                ) ?>

            </span>

        </div>

    <?php endif; ?>


    <!-- Document subject -->

    <section class="iv-card iv-subject-card">

        <div class="iv-subject-top">

            <span class="iv-small-label">
                د مکتوب موضوع
            </span>

            <?php if ($isArchived): ?>

                <span class="iv-badge iv-archived">
                    ارشیف شوی
                </span>

            <?php else: ?>

                <span class="iv-badge iv-active">
                    فعال
                </span>

            <?php endif; ?>

        </div>

        <h2>

            <?= incomingViewValue(
                $letter['subject']
            ) ?>

        </h2>

    </section>


    <!-- Basic information -->

    <section class="iv-card">

        <h2 class="iv-section-title">

            <i class="fas fa-info-circle"></i>

            د مکتوب اساسي معلومات

        </h2>

        <div class="iv-info-grid">

            <?php

            $basicInformation = [

                'د ثبت ګڼه' =>
                    $letter['register_no'],

                'صادره ګڼه' =>
                    $letter['original_outgoing_no'],

                'رسید ګڼه' =>
                    $letter['original_receipt_no'],

                'د دوسیې ګڼه' =>
                    $letter['file_no'],

                'د مکتوب اصلي نېټه' =>
                    $letter['letter_date'],

                'د ترلاسه کولو نېټه' =>
                    $letter['received_date'],

                'د ثبت نېټه' =>
                    $letter['registration_date'],

                'د پاڼو شمېر' =>
                    $letter['page_count'],

                'تأیید کوونکی' =>
                    $letter['approver_name']

            ];

            ?>

            <?php foreach (
                $basicInformation as $label => $value
            ): ?>

                <div class="iv-info-item">

                    <span class="iv-info-label">

                        <?= incomingViewEscape($label) ?>

                    </span>

                    <strong class="iv-info-value">

                        <?= incomingViewValue($value) ?>

                    </strong>

                </div>

            <?php endforeach; ?>


            <!-- Urgency -->

            <div class="iv-info-item">

                <span class="iv-info-label">
                    عاجلیت
                </span>

                <div>

                    <span class="iv-badge
                        <?= $isUrgent
                            ? 'iv-urgent'
                            : 'iv-active' ?>">

                        <?= $isUrgent
                            ? 'عاجل'
                            : 'عادي' ?>

                    </span>

                </div>

            </div>


            <!-- Confidentiality -->

            <div class="iv-info-item">

                <span class="iv-info-label">
                    محرمیت
                </span>

                <div>

                    <span class="iv-badge
                        <?= $isHighlySecret
                            ? 'iv-high-secret'
                            : 'iv-secret' ?>">

                        <?= $isHighlySecret
                            ? 'ډېر محرم'
                            : 'محرم' ?>

                    </span>

                </div>

            </div>

        </div>

    </section>


    <!-- Sending organization -->

    <section class="iv-card">

        <h2 class="iv-section-title">

            <i class="fas fa-building"></i>

            د رالېږونکې ادارې معلومات

        </h2>

        <div class="iv-info-grid">

            <div class="iv-info-item">

                <span class="iv-info-label">
                    رالېږونکې اداره
                </span>

                <strong class="iv-info-value">

                    <?= incomingViewValue(
                        $letter['organization_name']
                    ) ?>

                </strong>

            </div>

            <div class="iv-info-item">

                <span class="iv-info-label">
                    رالېږونکی شخص
                </span>

                <strong class="iv-info-value">

                    <?= incomingViewValue(
                        $letter['sender_name']
                    ) ?>

                </strong>

            </div>

        </div>

    </section>


    <!-- Description -->

    <section class="iv-card">

        <h2 class="iv-section-title">

            <i class="fas fa-align-right"></i>

            تشریحات

        </h2>

        <div class="iv-description">

            <?= nl2br(
                incomingViewValue(
                    $letter['description']
                )
            ) ?>

        </div>

    </section>


    <!-- Attachments -->

    <section class="iv-card">

        <div class="iv-attachment-heading">

            <h2 class="iv-section-title">

                <i class="fas fa-paperclip"></i>

                د مکتوب اړوند فایلونه

            </h2>

            <span class="iv-attachment-total">

                <?= count($attachments) ?> فایلونه

            </span>

        </div>


        <!-- Attachment statistics -->

        <div class="iv-attachment-stats">

            <span>

                <i class="fas fa-image"></i>

                عکسونه: <?= $imageCount ?>

            </span>

            <span>

                <i class="fas fa-file-pdf"></i>

                PDF: <?= $pdfCount ?>

            </span>

        </div>


        <?php if (empty($attachments)): ?>

            <div class="iv-empty-attachments">

                <i class="fas fa-folder-open"></i>

                <p>هیڅ اړوند فایل نشته.</p>

            </div>

        <?php else: ?>

            <div class="iv-attachments-grid">

                <?php foreach (
                    $attachments as $attachment
                ): ?>

                    <?php

                    $attachmentId =
                        (int) $attachment['id'];

                    $attachmentUrl =
                        'attachment.php?id='
                        . $attachmentId;

                    $isImage = in_array(
                        $attachment['mime_type'],
                        ['image/jpeg', 'image/png'],
                        true
                    );

                    $isPdf =
                        $attachment['mime_type']
                        === 'application/pdf';

                    ?>

                    <article class="iv-attachment-card">

                        <!-- Preview -->

                        <?php if ($isImage): ?>

                            <a href="<?= $attachmentUrl ?>"
                               target="_blank"
                               rel="noopener noreferrer"
                               class="iv-image-preview">

                                <img
                                    src="<?= $attachmentUrl ?>"
                                    alt="د مکتوب عکس"
                                    loading="lazy">

                            </a>

                        <?php elseif ($isPdf): ?>

                            <a href="<?= $attachmentUrl ?>"
                               target="_blank"
                               rel="noopener noreferrer"
                               class="iv-pdf-preview">

                                <i class="fas fa-file-pdf"></i>

                                <strong>PDF</strong>

                                <span>د مکتوب فایل</span>

                            </a>

                        <?php else: ?>

                            <div class="iv-pdf-preview">

                                <i class="fas fa-file"></i>

                                <span>نامعلوم فایل</span>

                            </div>

                        <?php endif; ?>


                        <!-- File information -->

                        <div class="iv-file-information">

                            <strong class="iv-file-name">

                                <?= incomingViewValue(
                                    $attachment['file_name']
                                ) ?>

                            </strong>

                            <span class="iv-file-size">

                                <?= incomingFileSize(
                                    (int) $attachment['file_size']
                                ) ?>

                            </span>

                        </div>


                        <!-- File actions -->

                        <?php if ($isImage || $isPdf): ?>

                            <div class="iv-file-actions">

                                <a
                                    href="<?= $attachmentUrl ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="iv-btn iv-view-btn">

                                    <i class="fas fa-eye"></i>

                                    کتل

                                </a>

                                <a
                                    href="<?= $attachmentUrl ?>&amp;download=1"
                                    class="iv-btn iv-download-btn">

                                    <i class="fas fa-download"></i>

                                    ډاونلوډ

                                </a>

                            </div>

                        <?php endif; ?>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>


    <!-- Registrar information -->

    <section class="iv-card">

        <h2 class="iv-section-title">

            <i class="fas fa-user"></i>

            د ثبت کوونکي معلومات

        </h2>

        <div class="iv-info-grid">

            <div class="iv-info-item">

                <span class="iv-info-label">
                    ثبت کوونکی
                </span>

                <strong class="iv-info-value">

                    <?= incomingViewValue(
                        $letter['registrar_name']
                    ) ?>

                </strong>

            </div>

            <div class="iv-info-item">

                <span class="iv-info-label">
                    د ثبت وخت
                </span>

                <strong class="iv-info-value">

                    <?= incomingViewValue(
                        $letter['created_at']
                    ) ?>

                </strong>

            </div>

            <div class="iv-info-item">

                <span class="iv-info-label">
                    وروستی بدلون
                </span>

                <strong class="iv-info-value">

                    <?= incomingViewValue(
                        $letter['updated_at']
                    ) ?>

                </strong>

            </div>

            <?php if ($isArchived): ?>

                <div class="iv-info-item">

                    <span class="iv-info-label">
                        ارشیف کوونکی
                    </span>

                    <strong class="iv-info-value">

                        <?= incomingViewValue(
                            $letter['archived_by_name']
                        ) ?>

                    </strong>

                </div>

            <?php endif; ?>

        </div>

    </section>

</div>

<?php

require_once __DIR__ . '/../../includes/footer.php';

?>