<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
$success = $_SESSION['success'] ?? '';
$error = $_SESSION['error'] ?? '';

unset(
    $_SESSION['success'],
    $_SESSION['error']
);

$page_title = "د صادره مکتوبونو مدیریت";

function outgoingEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// Search and filters

$search = cleanInput($_GET['search'] ?? '');
$urgency = cleanInput($_GET['urgency'] ?? '');
$confidentiality = cleanInput($_GET['confidentiality'] ?? '');
$organization = cleanInput($_GET['organization'] ?? '');
$fromDate = cleanInput($_GET['from_date'] ?? '');
$toDate = cleanInput($_GET['to_date'] ?? '');

$page = max(1, (int) ($_GET['page'] ?? 1));

$limit = 10;

// Statistics

$stats = $pdo->query("
    SELECT
        COUNT(CASE WHEN deleted_at IS NULL THEN 1 END)
            AS total,

        COUNT(CASE WHEN deleted_at IS NULL
            AND urgency = 'urgent' THEN 1 END)
            AS urgent,

        COUNT(CASE WHEN deleted_at IS NOT NULL THEN 1 END)
            AS archived

    FROM outgoing_letters
")->fetch();

$totalRecipients = $pdo->query("
    SELECT COUNT(*)
    FROM outgoing_recipients r
    INNER JOIN outgoing_letters ol
        ON ol.id = r.outgoing_id
    WHERE ol.deleted_at IS NULL
")->fetchColumn();

// Organizations

$organizations = $pdo->query("
    SELECT id, organization_name
    FROM organizations
    ORDER BY organization_name
")->fetchAll();

// Dynamic conditions

$conditions = ["ol.deleted_at IS NULL"];

$params = [];

// Search

// Master Search

buildOutgoingMasterSearch(
    $search,
    $conditions,
    $params
);
// Urgency

if (in_array($urgency, ['normal', 'urgent'], true)) {

    $conditions[] = "ol.urgency = ?";

    $params[] = $urgency;
}

// Confidentiality

if (in_array(
    $confidentiality,
    ['secret', 'highly_secret'],
    true
)) {

    $conditions[] = "ol.confidentiality = ?";

    $params[] = $confidentiality;
}

// Organization

if (
    $organization !== '' &&
    ctype_digit($organization)
) {

    $conditions[] = "EXISTS (
        SELECT 1
        FROM outgoing_recipients r
        WHERE r.outgoing_id = ol.id
        AND r.organization_id = ?
    )";

    $params[] = $organization;
}

// Date validation

function validOutgoingDate(string $date): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $date);

    return $d && $d->format('Y-m-d') === $date;
}

if (validOutgoingDate($fromDate)) {

    $conditions[] = "ol.registration_date >= ?";

    $params[] = $fromDate;
}

if (validOutgoingDate($toDate)) {

    $conditions[] = "ol.registration_date <= ?";

    $params[] = $toDate;
}

$where = implode(' AND ', $conditions);

// Count filtered records

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM outgoing_letters ol
    WHERE $where
");

$countStmt->execute($params);

$totalRecords = (int) $countStmt->fetchColumn();

$totalPages = max(
    1,
    (int) ceil($totalRecords / $limit)
);

$page = min($page, $totalPages);

$offset = ($page - 1) * $limit;

// Get letters

$sql = "
    SELECT
        ol.*,

        (
            SELECT COUNT(*)
            FROM outgoing_recipients r
            WHERE r.outgoing_id = ol.id
        ) AS recipient_count,

        (
            SELECT COUNT(*)
            FROM document_attachments da
            WHERE da.outgoing_id = ol.id
            AND da.mime_type IN (
                'image/jpeg',
                'image/png'
            )
        ) AS image_count,

        (
            SELECT COUNT(*)
            FROM document_attachments da
            WHERE da.outgoing_id = ol.id
            AND da.mime_type = 'application/pdf'
        ) AS pdf_count

    FROM outgoing_letters ol

    WHERE $where

    ORDER BY ol.id DESC

    LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($sql);

$stmt->execute($params);

$letters = $stmt->fetchAll();

// Pagination URL

function outgoingPageUrl(int $page): string
{
    $query = $_GET;

    $query['page'] = $page;

    return '?' . http_build_query($query);
}

require_once BASE_PATH . '/includes/header.php';

?>

<div class="outgoing-page" dir="rtl">
    <?php if ($success !== ''): ?>

    <div class="document-alert alert-success">

        <?= outgoingEscape($success) ?>

    </div>

<?php endif; ?>


<?php if ($error !== ''): ?>

    <div class="document-alert alert-error">

        <?= outgoingEscape($error) ?>

    </div>

<?php endif; ?>

    <!-- Page Heading -->

    <div class="outgoing-page-heading">

        <div>

            <h1>د صادره مکتوبونو مدیریت</h1>

            <p>
                د صادره مکتوبونو لټون، کتنه او مدیریت
            </p>

        </div>

        <a href="<?= BASE_URL ?>/admin/outgoing/create.php"
           class="outgoing-btn outgoing-btn-primary">

            <i class="fa-solid fa-file-circle-plus"></i>

            نوی مکتوب ثبت کړئ

        </a>

    </div>
    <?php

$printFilters = [
    'mode' => 'filtered',
    'search' => $search,
    'organization' => $organization,
    'urgency' => $urgency,
    'confidentiality' => $confidentiality,
    'from_date' => $fromDate,
    'to_date' => $toDate
];

$filteredPrintUrl = 'print.php?' .
    http_build_query($printFilters);

?>

<div class="outgoing-print-toolbar">

    <div class="print-toolbar-label">

        <strong>د مکتوبونو چاپ</strong>

        <small id="selectedPrintCount">

            0 مکتوبونه انتخاب شوي

        </small>

    </div>

    <div class="outgoing-print-actions">

        <a href="print.php?mode=all"
           target="_blank"
           rel="noopener noreferrer"
           class="report-print-btn print-all-btn">

            ټول مکتوبونه چاپول<i class="fa-solid fa-print"></i> 

        </a>

        <a href="<?= outgoingEscape($filteredPrintUrl) ?>"
           target="_blank"
           rel="noopener noreferrer"
           class="report-print-btn print-filtered-btn">

            دلټون پایلي چاپول <i class="fa-solid fa-filter"></i>

        </a>

        <button type="button"
                id="printSelectedBtn"
                class="report-print-btn print-selected-btn"
                disabled>

         ټاکل شوي مکتوبه چاپول  <i class="fa-solid fa-list-check"></i>

        </button>

    </div>

</div>
<div class="archive-navigation">

    <a href="index.php"
       class="archive-nav-link active">

        فعال مکتوبونه

        <span>
            <?= (int) $stats['total'] ?>
        </span>

    </a>

    <a href="archived.php"
       class="archive-nav-link">

        ارشیف شوي مکتوبونه

        <span>
            <?= (int) $stats['archived'] ?>
        </span>

    </a>

</div>

    <!-- Statistics Cards -->

    <div class="outgoing-stats">

        <div class="outgoing-stat-card stat-blue">

            <div class="stat-information">

                <span>ټول فعال مکتوبونه</span>

                <h2><?= number_format($stats['total']) ?></h2>

                <small>ثبت شوي صادره مکتوبونه</small>

            </div>

            <div class="outgoing-stat-icon"><i class="fa-solid fa-file-lines"></i></div>

        </div>


        <div class="outgoing-stat-card stat-green">

            <div class="stat-information">

                <span>ټول ترلاسه کوونکي</span>

                <h2><?= number_format($totalRecipients) ?></h2>

                <small>ادارو ته د استولو شمېر</small>

            </div>

            <div class="outgoing-stat-icon"><i class="fa-solid fa-building"></i></div>

        </div>


        <div class="outgoing-stat-card stat-orange">

            <div class="stat-information">

                <span>عاجل مکتوبونه</span>

                <h2><?= number_format($stats['urgent']) ?></h2>

                <small>عاجل ثبت شوي مکتوبونه</small>

            </div>

            <div class="outgoing-stat-icon"><i class="fa-solid fa-circle-exclamation"></i></div>

        </div>


        <div class="outgoing-stat-card stat-purple">

            <div class="stat-information">

                <span>ارشیف شوي مکتوبونه</span>

                <h2><?= number_format($stats['archived']) ?></h2>

                <small>غیرفعال مکتوبونه</small>

            </div>

            <div class="outgoing-stat-icon"><i class="fa-solid fa-box-archive"></i></div>

        </div>

    </div>


    <!-- Search and Filters -->

    <!-- =====================================
     MASTER SEARCH
====================================== -->

<div class="master-search-container">

    <form method="GET"
          action="index.php"
          class="master-search-form">

        <div class="master-search-input-wrapper">

            <i class="fas fa-search master-search-icon"></i>

            <input
                type="search"
                name="search"
                id="masterSearch"
                class="master-search-input"
                placeholder="د ګڼه، موضوع، ادارې، نېټې او نورو معلوماتو لټون..."
                value="<?= outgoingEscape($search) ?>"
                maxlength="250"
                autocomplete="off"
                aria-label="د صادره مکتوبونو لټون">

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
                class="master-search-button">

            <i class="fa-solid fa-magnifying-glass"></i>

            لټون

        </button>

    </form>

    <?php if ($search !== ''): ?>

        <div class="master-search-results">

            د

            <strong>
                <?= outgoingEscape($search) ?>
            </strong>

            لپاره

            <strong>
                <?= (int) $totalRecords ?>
            </strong>

            مکتوبونه پیدا شول.

        </div>

    <?php endif; ?>

</div>


    <!-- Letters Table -->

    <div class="outgoing-panel outgoing-table-panel">

        <div class="outgoing-table-heading">

            <div>

                <h3>  <i class="fa-solid fa-list-check"></i> دصادره مکتوبونو لیست</h3>

                <p>ټول ثبت شوي فعال مکتوبونه</p>

            </div>

            <span class="outgoing-result-count">

                <?= number_format($totalRecords) ?> مکتوبونه

            </span>

        </div>


        <div class="outgoing-table-responsive">

            <table class="outgoing-table">

                <thead>

                    <tr>
                        <th class="print-checkbox-cell">
    <input type="checkbox"
           id="selectAllLetters"
           class="print-checkbox"
           aria-label="ټول مکتوبونه انتخاب کړئ">
</th>

                        <th>شمېره</th>

                        <th>ثبت ګڼه</th>

                        <th>صادرې ګڼه</th>

                        <th>موضوع</th>

                        <th>ادارې</th>

                        <th>د ثبت نېټه</th>

                        <th>عاجلیت</th>

                        <th>محرمیت</th>

                        <th>فایلونه</th>

                        <th>عملیات</th>

                    </tr>

                </thead>

                <tbody>

                    <?php if (empty($letters)): ?>

                        <tr>

                            <td colspan="11">

                                <div class="outgoing-empty">

                                    <div>📂</div>

                                    <h3>هیڅ مکتوب پیدا نه شو</h3>

                                    <p>
                                        د لټون معلومات بدل کړئ
                                        یا نوی مکتوب ثبت کړئ.
                                    </p>

                                    <a href="create.php"
                                       class="outgoing-btn outgoing-btn-primary">

                                        نوی مکتوب

                                    </a>

                                </div>

                            </td>

                        </tr>

                    <?php else: ?>

                        <?php foreach ($letters as $index => $letter): ?>

                            <tr>
       <td class="print-checkbox-cell">
    <input type="checkbox"
           class="letter-print-checkbox print-checkbox"
           value="<?= (int) $letter['id'] ?>"
           aria-label="مکتوب انتخاب کړئ">
</td>
                                <td>
                                    <?= $offset + $index + 1 ?>
                                </td>


                                <td>

                                    <span class="outgoing-register-number">

                                        <?= outgoingEscape(
                                            $letter['register_no']
                                        ) ?>

                                    </span>

                                </td>


                                <td>

                                    <?= outgoingEscape(
                                        $letter['outgoing_no']
                                    ) ?>

                                </td>


                                <td class="outgoing-subject">

                                    <?= outgoingEscape(
                                        $letter['subject']
                                    ) ?>

                                </td>


                                <td>

                                    <span class="outgoing-recipient-count">

                                        <?= (int) $letter['recipient_count'] ?>

                                        ادارې

                                    </span>

                                </td>


                                <td class="outgoing-date">

                                    <?= outgoingEscape(
                                        $letter['registration_date']
                                    ) ?>

                                </td>


                                <td>

                                    <?php if ($letter['urgency'] === 'urgent'): ?>

                                        <span class="outgoing-status status-urgent">
                                            عاجل
                                        </span>

                                    <?php else: ?>

                                        <span class="outgoing-status status-normal">
                                            عادي
                                        </span>

                                    <?php endif; ?>

                                </td>


                                <td>

                                    <?php if (
                                        $letter['confidentiality']
                                        === 'highly_secret'
                                    ): ?>

                                        <span class="outgoing-status status-high-secret">

                                            ډېر محرم

                                        </span>

                                    <?php else: ?>

                                        <span class="outgoing-status status-secret">

                                            محرم

                                        </span>

                                    <?php endif; ?>

                                </td>


                                <td>

                                    <div class="outgoing-file-counts">

                                        <span class="outgoing-image-count"
                                              title="د عکسونو شمېر">

                                            <i class="fa-solid fa-image"></i> <?= (int) $letter['image_count'] ?>

                                        </span>

                                        <span class="outgoing-pdf-count"
                                              title="د PDF فایلونو شمېر">

                                            <i class="fa-solid fa-file-pdf"></i> <?= (int) $letter['pdf_count'] ?>

                                        </span>

                                    </div>

                                </td>


                                <td>

                                    <div class="outgoing-row-actions">

                                        <a href="view.php?id=<?= (int) $letter['id'] ?>"
                                           class="outgoing-action action-view"
                                           title="د مکتوب کتنه">

                                          <i class="fa-solid fa-eye"></i>

                                        </a>

                                        <a href="edit.php?id=<?= (int) $letter['id'] ?>"
                                           class="outgoing-action action-edit"
                                           title="د مکتوب اصلاح">

                                            <i class="fa-solid fa-pen-to-square"></i>

                                        </a>

                                        <a href="print.php?mode=single&id=<?= (int) $letter['id'] ?>"
   target="_blank"
   rel="noopener noreferrer"
   class="outgoing-action action-print">

   <i class="fa-solid fa-print"></i>

</a>
                                        <form method="POST"
      action="archive.php"
      class="archive-action-form"
      data-confirm-action="archive"
      data-document="<?= outgoingEscape(
          $letter['subject']
      ) ?>">

    <input type="hidden"
           name="csrf_token"
           value="<?= outgoingEscape(csrfToken()) ?>">

    <input type="hidden"
           name="id"
           value="<?= (int) $letter['id'] ?>">

    <button type="submit"
            class="archive-row-btn">

        ارشیف<i class="fa-solid fa-box-archive"></i>

    </button>

</form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>


        <!-- Pagination -->

        <div class="outgoing-pagination">

            <div class="outgoing-pagination-info">

                له <?= $totalRecords > 0 ? $offset + 1 : 0 ?>

                څخه تر

                <?= min($offset + $limit, $totalRecords) ?>

                پورې، ټول <?= $totalRecords ?> مکتوبونه

            </div>

            <div class="outgoing-page-links">

                <?php if ($page > 1): ?>

                    <a href="<?= outgoingEscape(
                        outgoingPageUrl($page - 1)
                    ) ?>">

                        مخکینۍ

                    </a>

                <?php endif; ?>


                <?php for (
                    $i = max(1, $page - 2);
                    $i <= min($totalPages, $page + 2);
                    $i++
                ): ?>

                    <a href="<?= outgoingEscape(
                        outgoingPageUrl($i)
                    ) ?>"

                       class="<?= $i === $page ? 'active' : '' ?>">

                        <?= $i ?>

                    </a>

                <?php endfor; ?>


                <?php if ($page < $totalPages): ?>

                    <a href="<?= outgoingEscape(
                        outgoingPageUrl($page + 1)
                    ) ?>">

                        راتلونکې

                    </a>

                <?php endif; ?>

            </div>

        </div>

    </div>

</div>
<script
    src="<?= BASE_URL ?>/assets/js/outgoing-print.js?v=2"
    defer>
</script>
<?php

require_once BASE_PATH . '/includes/footer.php';

?>