
<?php

require_once '../../config/database.php';
require_once '../../includes/auth.php';
require_once '../../includes/functions.php';

requireLogin();

$page_title = 'د فیصلې بشپړ معلومات';


/* =====================================
   HELPER FUNCTIONS
===================================== */

function dvEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function dvValue($value): string
{
    return $value === null || $value === ''
        ? '—'
        : dvEscape($value);
}

function dvFileSize($bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }

    return number_format($bytes / 1024, 1) . ' KB';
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
   FETCH DECISION
===================================== */

$stmt = $pdo->prepare("
    SELECT

        dl.*,

        u.full_name AS registrar_name,

        au.full_name AS archived_by_name

    FROM decision_letters dl

    LEFT JOIN users u
        ON u.id = dl.created_by

    LEFT JOIN users au
        ON au.id = dl.deleted_by

    WHERE dl.id = ?

    LIMIT 1
");

$stmt->execute([$id]);

$decision = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$decision) {

    http_response_code(404);

    exit('فیصله پیدا نه شوه.');
}


/* =====================================
   FETCH ATTACHMENTS
===================================== */

$stmt = $pdo->prepare("
    SELECT

        id,
        file_name,
        mime_type,
        file_size,
        uploaded_at

    FROM document_attachments

    WHERE decision_id = ?

    ORDER BY id ASC
");

$stmt->execute([$id]);

$attachments = $stmt->fetchAll(PDO::FETCH_ASSOC);


/* =====================================
   DECISION STATUS
===================================== */

$isArchived = $decision['deleted_at'] !== null;

$backUrl = $isArchived
    ? 'archived.php'
    : 'index.php';


/* =====================================
   FLASH MESSAGES
===================================== */

$successMessage = $_SESSION['decision_success'] ?? '';

$errorMessage = $_SESSION['decision_error'] ?? '';

unset(
    $_SESSION['decision_success'],
    $_SESSION['decision_error']
);

require_once '../../includes/header.php';

?>


<div class="decision-page module-decisions decision-view-page"
     dir="rtl">


    <!-- Page Header -->

    <div class="decision-page-header">

        <div class="decision-heading">

            <div class="decision-heading-icon">

                <i class="fa-solid fa-scale-balanced"></i>

            </div>

            <div>

                <h1>د فیصلې بشپړ معلومات</h1>

                <p>
                    د ثبت ګڼه:

                    <?= dvValue($decision['register_no']) ?>
                </p>

            </div>

        </div>


        <div class="decision-view-actions">

            <?php if (!$isArchived): ?>

                <a href="edit.php?id=<?= $id ?>"
                   class="decision-header-btn">

                    <i class="fa-solid fa-pen-to-square"></i>

                    سمون

                </a>

                <a href="print.php?mode=single&amp;id=<?= $id ?>"
                   class="decision-header-btn"
                   target="_blank"
                   rel="noopener">

                    <i class="fa-solid fa-print"></i>

                    چاپ

                </a>

            <?php endif; ?>


            <a href="<?= dvEscape($backUrl) ?>"
               class="decision-back-btn">

                <i class="fa-solid fa-arrow-right"></i>

                بېرته

            </a>

        </div>

    </div>


    <!-- Success Message -->

    <?php if ($successMessage !== ''): ?>

        <div class="decision-alert decision-alert-success">

            <i class="fa-solid fa-circle-check"></i>

            <?= dvEscape($successMessage) ?>

        </div>

    <?php endif; ?>


    <!-- Error Message -->

    <?php if ($errorMessage !== ''): ?>

        <div class="decision-alert decision-alert-error">

            <i class="fa-solid fa-circle-exclamation"></i>

            <?= dvEscape($errorMessage) ?>

        </div>

    <?php endif; ?>


    <!-- Archive Notice -->

    <?php if ($isArchived): ?>

        <div class="decision-archive-notice">

            <i class="fa-solid fa-box-archive"></i>

            <div>

                <strong>دا فیصله ارشیف شوې ده.</strong>

                <span>

                    د ارشیف نېټه:

                    <?= dvValue($decision['deleted_at']) ?>

                    |

                    ارشیف کوونکی:

                    <?= dvValue($decision['archived_by_name']) ?>

                </span>

            </div>

        </div>

    <?php endif; ?>


    <!-- Basic Information -->

    <section class="decision-card">

        <div class="decision-card-header">

            <i class="fa-solid fa-circle-info"></i>

            <h2>د فیصلې اساسي معلومات</h2>

            <span class="decision-status <?= $isArchived
                ? 'status-archived'
                : 'status-active' ?>">

                <?= $isArchived ? 'ارشیف شوې' : 'فعاله' ?>

            </span>

        </div>

        <div class="decision-card-body">

            <div class="decision-detail-grid">

                <?php

                $basicFields = [

                    [
                        'label' => 'د ثبت ګڼه',
                        'value' => $decision['register_no'],
                        'icon' => 'fa-hashtag'
                    ],

                    [
                        'label' => 'د دوسیې ګڼه',
                        'value' => $decision['file_no'],
                        'icon' => 'fa-folder'
                    ],

                    [
                        'label' => 'د فیصلې نېټه',
                        'value' => $decision['decision_date'],
                        'icon' => 'fa-calendar-days'
                    ],

                    [
                        'label' => 'فیصله کوونکی',
                        'value' => $decision['decision_maker'],
                        'icon' => 'fa-user-check'
                    ]

                ];

                ?>

                <?php foreach ($basicFields as $field): ?>

                    <div class="decision-detail-item">

                        <span class="decision-detail-label">

                            <i class="fa-solid <?= $field['icon'] ?>"></i>

                            <?= dvEscape($field['label']) ?>

                        </span>

                        <strong>

                            <?= dvValue($field['value']) ?>

                        </strong>

                    </div>

                <?php endforeach; ?>

            </div>

        </div>

    </section>


    <!-- Both Parties -->

    <div class="decision-parties decision-view-parties">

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
                'icon' => 'fa-user'
            ],

            'father_name' => [
                'label' => 'د پلار نوم',
                'icon' => 'fa-user'
            ],

            'province' => [
                'label' => 'ولایت',
                'icon' => 'fa-location-dot'
            ],

            'district' => [
                'label' => 'ولسوالي',
                'icon' => 'fa-map-location-dot'
            ]

        ];

        ?>

        <?php foreach ($parties as $key => $party): ?>

            <section class="decision-card decision-party-card decision-party-<?= $key ?>">

                <div class="decision-card-header">

                    <span class="decision-party-number">

                        <?= $party['number'] ?>

                    </span>

                    <h2><?= dvEscape($party['title']) ?></h2>

                </div>

                <div class="decision-card-body">

                    <div class="decision-party-detail-grid">

                        <?php foreach ($partyFields as $field => $info): ?>

                            <?php

                            $column = $key . '_party_' . $field;

                            ?>

                            <div class="decision-detail-item">

                                <span class="decision-detail-label">

                                    <i class="fa-solid <?= $info['icon'] ?>"></i>

                                    <?= dvEscape($info['label']) ?>

                                </span>

                                <strong>

                                    <?= dvValue($decision[$column]) ?>

                                </strong>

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

            <h2>د فیصلې خلاصه</h2>

        </div>

        <div class="decision-card-body">

            <div class="decision-summary-content">

                <?= nl2br(dvValue($decision['summary'])) ?>

            </div>

        </div>

    </section>


    <!-- Attachments -->

    <section class="decision-card">

        <div class="decision-card-header">

            <i class="fa-solid fa-paperclip"></i>

            <h2>د فیصلې ضمیمې</h2>

            <span class="decision-table-count">

                <?= count($attachments) ?> فایلونه

            </span>

        </div>

        <div class="decision-card-body">

            <?php if (empty($attachments)): ?>

                <div class="decision-empty-attachments">

                    <i class="fa-solid fa-folder-open"></i>

                    دې فیصلې ته کوم فایل نه دی ضمیمه شوی.

                </div>

            <?php else: ?>

                <div class="decision-attachments-grid">

                    <?php foreach ($attachments as $file): ?>

                        <?php

                        $fileId = (int) $file['id'];

                        $isImage = in_array(
                            $file['mime_type'],
                            ['image/jpeg', 'image/png'],
                            true
                        );

                        $isPdf = $file['mime_type']
                            === 'application/pdf';

                        if (!$isImage && !$isPdf) {
                            continue;
                        }

                        $fileUrl = 'attachment.php?id=' . $fileId;

                        ?>


                        <div class="decision-attachment-card">


                            <!-- Attachment Thumbnail -->

                            <?php if ($isImage): ?>

                                <a href="<?= dvEscape($fileUrl) ?>"
                                   target="_blank"
                                   rel="noopener"
                                   class="decision-attachment-thumbnail">

                                    <img src="<?= dvEscape($fileUrl) ?>"
                                         alt="د فیصلې عکس"
                                         loading="lazy">

                                </a>

                            <?php else: ?>

                                <div class="decision-attachment-pdf">

                                    <i class="fa-solid fa-file-pdf"></i>

                                </div>

                            <?php endif; ?>


                            <!-- File Information -->

                            <div class="decision-attachment-info">

                                <strong title="<?= dvEscape($file['file_name']) ?>">

                                    <?= dvEscape($file['file_name']) ?>

                                </strong>

                                <span>

                                    <?= dvFileSize($file['file_size']) ?>

                                    |

                                    <?= $isImage ? 'عکس' : 'PDF' ?>

                                </span>


                                <!-- Attachment Actions -->

                                <div class="decision-attachment-actions">

                                    <a href="<?= dvEscape($fileUrl) ?>"
                                       target="_blank"
                                       rel="noopener"
                                       class="decision-file-view-btn">

                                        <i class="fa-solid fa-eye"></i>

                                        کتل

                                    </a>

                                    <a href="<?= dvEscape($fileUrl) ?>&amp;download=1"
                                       class="decision-file-download-btn">

                                        <i class="fa-solid fa-download"></i>

                                        ښکته کول

                                    </a>

                                </div>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>

    </section>


    <!-- Registration Information -->

    <section class="decision-card decision-record-information">

        <div class="decision-card-body">

            <div class="decision-record-grid">

                <div class="decision-record-item">

                    <i class="fa-solid fa-user-pen"></i>

                    <div>

                        <span>ثبت کوونکی</span>

                        <strong>

                            <?= dvValue($decision['registrar_name']) ?>

                        </strong>

                    </div>

                </div>


                <div class="decision-record-item">

                    <i class="fa-solid fa-clock"></i>

                    <div>

                        <span>د ثبت وخت</span>

                        <strong>

                            <?= dvValue($decision['created_at']) ?>

                        </strong>

                    </div>

                </div>


                <div class="decision-record-item">

                    <i class="fa-solid fa-clock-rotate-left"></i>

                    <div>

                        <span>وروستی بدلون</span>

                        <strong>

                            <?= dvValue($decision['updated_at']) ?>

                        </strong>

                    </div>

                </div>

            </div>

        </div>

    </section>

</div>

<?php require_once '../../includes/footer.php'; ?>
