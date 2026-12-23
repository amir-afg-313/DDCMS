
<?php

require_once '../../config/database.php';
require_once '../../includes/auth.php';
require_once '../../includes/functions.php';

requireLogin();

$page_title = 'د فیصلو مدیریت';


/* =====================================
   HELPER FUNCTIONS
===================================== */

function decisionListEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}


function decisionListValue($value): string
{
    return $value === null || $value === ''
        ? '—'
        : decisionListEscape($value);
}


/* =====================================
   SEARCH AND PAGINATION
===================================== */

$search = isset($_GET['search'])
    && is_string($_GET['search'])
    ? mb_substr(trim($_GET['search']), 0, 250)
    : '';

$page = filter_var(
    $_GET['page'] ?? 1,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

$page = $page ?: 1;

$limit = 15;


/* =====================================
   CURRENT MONTH
===================================== */

$now = new DateTimeImmutable(
    'now',
    new DateTimeZone('Asia/Kabul')
);

$monthStart = $now
    ->modify('first day of this month')
    ->format('Y-m-d');

$nextMonth = $now
    ->modify('first day of next month')
    ->format('Y-m-d');


/* =====================================
   STATISTICS
===================================== */

$stmt = $pdo->prepare("
    SELECT

        COUNT(
            CASE WHEN deleted_at IS NULL
            THEN 1 END
        ) AS active_count,

        COUNT(
            CASE WHEN deleted_at IS NOT NULL
            THEN 1 END
        ) AS archived_count,

        COUNT(
            CASE WHEN deleted_at IS NULL
            AND decision_date >= ?
            AND decision_date < ?
            THEN 1 END
        ) AS monthly_count

    FROM decision_letters
");

$stmt->execute([
    $monthStart,
    $nextMonth
]);

$stats = $stmt->fetch(PDO::FETCH_ASSOC);


$attachmentCount = (int) $pdo->query("
    SELECT COUNT(*)
    FROM document_attachments da

    INNER JOIN decision_letters dl
        ON dl.id = da.decision_id

    WHERE dl.deleted_at IS NULL
")->fetchColumn();


/* =====================================
   MASTER SEARCH
===================================== */

$conditions = [
    'dl.deleted_at IS NULL'
];

$params = [];

buildDecisionMasterSearch(
    $search,
    $conditions,
    $params
);

$where = implode(' AND ', $conditions);


/* =====================================
   COUNT MATCHING RECORDS
===================================== */

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM decision_letters dl
    WHERE $where
");

$stmt->execute($params);

$totalRecords = (int) $stmt->fetchColumn();

$totalPages = max(
    1,
    (int) ceil($totalRecords / $limit)
);

$page = min($page, $totalPages);

$offset = ($page - 1) * $limit;


/* =====================================
   FETCH DECISIONS
===================================== */

$stmt = $pdo->prepare("
    SELECT

        dl.*,

        u.full_name AS registrar_name,

        (
            SELECT COUNT(*)
            FROM document_attachments da
            WHERE da.decision_id = dl.id
            AND da.mime_type IN (
                'image/jpeg',
                'image/png'
            )
        ) AS image_count,

        (
            SELECT COUNT(*)
            FROM document_attachments da
            WHERE da.decision_id = dl.id
            AND da.mime_type = 'application/pdf'
        ) AS pdf_count

    FROM decision_letters dl

    LEFT JOIN users u
        ON u.id = dl.created_by

    WHERE $where

    ORDER BY dl.id DESC

    LIMIT $limit OFFSET $offset
");

$stmt->execute($params);

$decisions = $stmt->fetchAll(PDO::FETCH_ASSOC);


/* =====================================
   PAGINATION URL
===================================== */

function decisionPageUrl(
    int $page,
    string $search
): string {

    return 'index.php?' . http_build_query([
        'page' => $page,
        'search' => $search
    ]);
}


/* =====================================
   FLASH MESSAGES
===================================== */

$successMessage = $_SESSION['decision_success'] ?? '';

$errorMessage = $_SESSION['decision_error'] ?? '';

unset(
    $_SESSION['decision_success'],
    $_SESSION['decision_error']
);

?>

<?php require_once '../../includes/header.php'; ?>

<div class="decision-page module-decisions decision-list-page"
     dir="rtl">


    <!-- Page Header -->

    <div class="decision-page-header">

        <div class="decision-heading">

            <div class="decision-heading-icon">

                <i class="fa-solid fa-scale-balanced"></i>

            </div>

            <div>

                <h1>د فیصلو مدیریت</h1>

                <p>د ثبت شویو فیصلو لټون او مدیریت</p>

            </div>

        </div>

        <a href="create.php"
           class="decision-new-btn">

            <i class="fa-solid fa-circle-plus"></i>

            نوې فیصله

        </a>

    </div>


    <!-- Success Message -->

    <?php if ($successMessage !== ''): ?>

        <div class="decision-alert decision-alert-success">

            <i class="fa-solid fa-circle-check"></i>

            <?= decisionListEscape($successMessage) ?>

        </div>

    <?php endif; ?>


    <!-- Error Message -->

    <?php if ($errorMessage !== ''): ?>

        <div class="decision-alert decision-alert-error">

            <i class="fa-solid fa-circle-exclamation"></i>

            <?= decisionListEscape($errorMessage) ?>

        </div>

    <?php endif; ?>


    <!-- Statistics -->

    <div class="decision-stats">

        <?php

        $statCards = [

            [
                'label' => 'فعالې فیصلې',
                'value' => $stats['active_count'],
                'icon' => 'fa-scale-balanced',
                'class' => 'stat-violet'
            ],

            [
                'label' => 'د روانې میاشتې فیصلې',
                'value' => $stats['monthly_count'],
                'icon' => 'fa-calendar-days',
                'class' => 'stat-blue'
            ],

            [
                'label' => 'ارشیف شوې فیصلې',
                'value' => $stats['archived_count'],
                'icon' => 'fa-box-archive',
                'class' => 'stat-amber'
            ],

            [
                'label' => 'د فعالو فیصلو ضمیمې',
                'value' => $attachmentCount,
                'icon' => 'fa-paperclip',
                'class' => 'stat-green'
            ]

        ];

        ?>

        <?php foreach ($statCards as $stat): ?>

            <div class="decision-stat-card <?= $stat['class'] ?>">

                <div class="decision-stat-icon">

                    <i class="fa-solid <?= $stat['icon'] ?>"></i>

                </div>

                <div class="decision-stat-info">

                    <span>
                        <?= decisionListEscape($stat['label']) ?>
                    </span>

                    <strong>
                        <?= number_format((int) $stat['value']) ?>
                    </strong>

                </div>

            </div>

        <?php endforeach; ?>

    </div>


    <!-- Active and Archived Navigation -->

    <div class="decision-navigation">

        <a href="index.php"
           class="decision-nav-link active">

            <i class="fa-solid fa-list-check"></i>

            فعالې فیصلې

            <span>
                <?= (int) $stats['active_count'] ?>
            </span>

        </a>

        <a href="archived.php"
           class="decision-nav-link">

            <i class="fa-solid fa-box-archive"></i>

            ارشیف شوې فیصلې

            <span>
                <?= (int) $stats['archived_count'] ?>
            </span>

        </a>

    </div>


    <!-- Master Search -->

    <div class="master-search-container">

        <form method="GET"
              action="index.php"
              class="master-search-form">

            <div class="master-search-input-wrapper">

                <i class="fa-solid fa-magnifying-glass"></i>

                <input type="search"
                       name="search"
                       id="masterSearch"
                       class="master-search-input"
                       maxlength="250"
                       aria-label="د فیصلو لټون"
                       placeholder="د نوم، دوسیې، نېټې، ولایت او نورو معلوماتو له مخې لټون..."
                       value="<?= decisionListEscape($search) ?>">

                <?php if ($search !== ''): ?>

                    <a href="index.php"
                       class="master-search-clear"
                       title="لټون پاکول"
                       aria-label="لټون پاکول">

                        <i class="fa-solid fa-xmark"></i>

                    </a>

                <?php endif; ?>

            </div>

            <button type="submit"
                    class="master-search-btn">

                <i class="fa-solid fa-magnifying-glass"></i>

                لټون

            </button>

        </form>

        <?php if ($search !== ''): ?>

            <div class="decision-search-result">

                <i class="fa-solid fa-circle-info"></i>

                <?= $totalRecords ?> فیصلې پیدا شوې.

            </div>

        <?php endif; ?>

    </div>


    <!-- Decisions Table -->

    <section class="decision-card decision-table-card">

        <div class="decision-card-header">

            <i class="fa-solid fa-list"></i>

            <h2>د ثبت شویو فیصلو لېست</h2>

            <span class="decision-table-count">

                <?= number_format($totalRecords) ?> فیصلې

            </span>

        </div>

        <div class="decision-table-wrapper">

            <table class="decision-table">

                <thead>

                    <tr>

                        <th>شمېره</th>

                        <th>د ثبت ګڼه</th>

                        <th>د دوسیې ګڼه</th>

                        <th>د فیصلې نېټه</th>

                        <th>لومړی طرف</th>

                        <th>دوهم طرف</th>

                        <th>فیصله کوونکی</th>

                        <th>ضمیمې</th>

                        <th>عملیات</th>

                    </tr>

                </thead>

                <tbody>

                    <?php if (empty($decisions)): ?>

                        <tr>

                            <td colspan="9">

                                <div class="decision-empty-state">

                                    <i class="fa-solid fa-folder-open"></i>

                                    <strong>
                                        هېڅ فیصله پیدا نه شوه
                                    </strong>

                                    <small>
                                        نوې فیصله ثبت کړئ یا د لټون کلمه بدله کړئ.
                                    </small>

                                    <a href="create.php"
                                       class="decision-submit-btn">

                                        <i class="fa-solid fa-plus"></i>

                                        نوې فیصله

                                    </a>

                                </div>

                            </td>

                        </tr>

                    <?php else: ?>

                        <?php foreach ($decisions as $index => $decision): ?>

                            <tr>

                                <td class="decision-row-number">

                                    <?= $offset + $index + 1 ?>

                                </td>


                                <!-- Registration Number -->

                                <td>

                                    <span class="decision-register-no">

                                        <?= decisionListEscape(
                                            $decision['register_no']
                                        ) ?>

                                    </span>

                                </td>


                                <!-- File Number -->

                                <td>

                                    <?= decisionListValue(
                                        $decision['file_no']
                                    ) ?>

                                </td>


                                <!-- Decision Date -->

                                <td class="decision-date">

                                    <?= decisionListValue(
                                        $decision['decision_date']
                                    ) ?>

                                </td>


                                <!-- First Party -->

                                <td>

                                    <div class="decision-person">

                                        <strong>

                                            <?= decisionListValue(
                                                $decision['first_party_name']
                                            ) ?>

                                        </strong>

                                        <?php if (!empty(
                                            $decision['first_party_father_name']
                                        )): ?>

                                            <small>

                                                د

                                                <?= decisionListEscape(
                                                    $decision['first_party_father_name']
                                                ) ?>

                                                زوی

                                            </small>

                                        <?php endif; ?>

                                    </div>

                                </td>


                                <!-- Second Party -->

                                <td>

                                    <div class="decision-person">

                                        <strong>

                                            <?= decisionListValue(
                                                $decision['second_party_name']
                                            ) ?>

                                        </strong>

                                        <?php if (!empty(
                                            $decision['second_party_father_name']
                                        )): ?>

                                            <small>

                                                د

                                                <?= decisionListEscape(
                                                    $decision['second_party_father_name']
                                                ) ?>

                                                زوی

                                            </small>

                                        <?php endif; ?>

                                    </div>

                                </td>


                                <!-- Decision Maker -->

                                <td>

                                    <?= decisionListValue(
                                        $decision['decision_maker']
                                    ) ?>

                                </td>


                                <!-- Attachments -->

                                <td>

                                    <div class="decision-file-counts">

                                        <?php if (
                                            (int) $decision['image_count'] > 0
                                        ): ?>

                                            <span class="decision-image-count"
                                                  title="عکسونه">

                                                <i class="fa-solid fa-image"></i>

                                                <?= (int) $decision['image_count'] ?>

                                            </span>

                                        <?php endif; ?>

                                        <?php if (
                                            (int) $decision['pdf_count'] > 0
                                        ): ?>

                                            <span class="decision-pdf-count"
                                                  title="PDF فایلونه">

                                                <i class="fa-solid fa-file-pdf"></i>

                                                <?= (int) $decision['pdf_count'] ?>

                                            </span>

                                        <?php endif; ?>

                                        <?php if (
                                            (int) $decision['image_count'] === 0
                                            &&
                                            (int) $decision['pdf_count'] === 0
                                        ): ?>

                                            <span class="decision-no-files">
                                                —
                                            </span>

                                        <?php endif; ?>

                                    </div>

                                </td>


                                <!-- Actions -->

                                <td>

                                    <div class="decision-row-actions">

                                        <a href="view.php?id=<?= (int) $decision['id'] ?>"
                                           class="decision-action-view"
                                           title="کتل"
                                           aria-label="فیصله کتل">

                                            <i class="fa-solid fa-eye"></i>

                                        </a>

                                        <a href="edit.php?id=<?= (int) $decision['id'] ?>"
                                           class="decision-action-edit"
                                           title="سمون"
                                           aria-label="فیصله سمول">

                                            <i class="fa-solid fa-pen-to-square"></i>

                                        </a>

                                        <a href="print.php?mode=single&amp;id=<?= (int) $decision['id'] ?>"
                                           class="decision-action-print"
                                           title="چاپ"
                                           aria-label="فیصله چاپول"
                                           target="_blank"
                                           rel="noopener">

                                            <i class="fa-solid fa-print"></i>

                                        </a>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>


        <!-- Pagination -->

        <div class="decision-pagination">

            <div class="decision-pagination-info">

                <?php if ($totalRecords > 0): ?>

                    له <?= $offset + 1 ?>

                    څخه تر

                    <?= min($offset + $limit, $totalRecords) ?>

                    پورې،

                    ټولې <?= $totalRecords ?> فیصلې

                <?php else: ?>

                    ټولې ۰ فیصلې

                <?php endif; ?>

            </div>


            <?php if ($totalPages > 1): ?>

                <div class="decision-pagination-links">

                    <?php if ($page > 1): ?>

                        <a href="<?= decisionListEscape(
                            decisionPageUrl($page - 1, $search)
                        ) ?>"
                           title="مخکینۍ صفحه">

                            <i class="fa-solid fa-chevron-right"></i>

                        </a>

                    <?php endif; ?>


                    <?php

                    $startPage = max(1, $page - 2);

                    $endPage = min(
                        $totalPages,
                        $page + 2
                    );

                    ?>


                    <?php for (
                        $i = $startPage;
                        $i <= $endPage;
                        $i++
                    ): ?>

                        <a href="<?= decisionListEscape(
                            decisionPageUrl($i, $search)
                        ) ?>"
                           class="<?= $i === $page ? 'active' : '' ?>"
                           <?= $i === $page ? 'aria-current="page"' : '' ?>>

                            <?= $i ?>

                        </a>

                    <?php endfor; ?>


                    <?php if ($page < $totalPages): ?>

                        <a href="<?= decisionListEscape(
                            decisionPageUrl($page + 1, $search)
                        ) ?>"
                           title="راتلونکې صفحه">

                            <i class="fa-solid fa-chevron-left"></i>

                        </a>

                    <?php endif; ?>

                </div>

            <?php endif; ?>

        </div>

    </section>

</div>

<?php require_once '../../includes/footer.php'; ?>
