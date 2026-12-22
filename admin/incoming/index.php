<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();

$page_title = 'د وارده مکتوبونو مدیریت';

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
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsed &&
        $parsed->format('Y-m-d') === $date;
}

function incomingGet(string $key): string
{
    return isset($_GET[$key]) && is_string($_GET[$key])
        ? trim($_GET[$key])
        : '';
}


// Flash messages

$success = $_SESSION['incoming_success'] ?? '';
$error = $_SESSION['incoming_error'] ?? '';

unset(
    $_SESSION['incoming_success'],
    $_SESSION['incoming_error']
);


// Search and filter values

$search = incomingGet('search');
$organization = incomingGet('organization');
$urgency = incomingGet('urgency');
$confidentiality = incomingGet('confidentiality');
$fromDate = incomingGet('from_date');
$toDate = incomingGet('to_date');


// Pagination

$page = max(1, (int) incomingGet('page'));

$limit = 10;


// Dashboard statistics

$stats = $pdo->query("
    SELECT
        COUNT(
            CASE WHEN deleted_at IS NULL THEN 1 END
        ) AS total_letters,

        COUNT(
            CASE
                WHEN deleted_at IS NULL
                AND urgency = 'urgent'
                THEN 1
            END
        ) AS urgent_letters,

        COUNT(
            CASE WHEN deleted_at IS NOT NULL THEN 1 END
        ) AS archived_letters

    FROM incoming_letters

")->fetch(PDO::FETCH_ASSOC);


// Count active attachments

$totalAttachments = $pdo->query("
    SELECT COUNT(*)

    FROM document_attachments da

    INNER JOIN incoming_letters il
        ON il.id = da.incoming_id

    WHERE il.deleted_at IS NULL

")->fetchColumn();


// Load incoming organizations

$organizations = $pdo->query("
    SELECT id, organization_name

    FROM organizations

    WHERE correspondence_direction IN (
        'incoming', 'both'
    )

    OR id IN (
        SELECT organization_id
        FROM incoming_letters
        WHERE organization_id IS NOT NULL
    )

    ORDER BY organization_name ASC

")->fetchAll(PDO::FETCH_ASSOC);


// Build query conditions

$conditions = [
    'il.deleted_at IS NULL'
];

$params = [];


// Search filter

// ===================================
// MASTER SEARCH
// ===================================

buildIncomingMasterSearch(
    $search,
    $conditions,
    $params
);


// Combine conditions

$where = implode(' AND ', $conditions);


// Count filtered records

$countStmt = $pdo->prepare("
    SELECT COUNT(*)

    FROM incoming_letters il

    LEFT JOIN organizations o
        ON o.id = il.organization_id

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


// Fetch incoming letters

$stmt = $pdo->prepare("
    SELECT

        il.*,

        o.organization_name,

        u.full_name AS registrar_name,

        (
            SELECT COUNT(*)

            FROM document_attachments da

            WHERE da.incoming_id = il.id

            AND da.mime_type IN (
                'image/jpeg',
                'image/png'
            )

        ) AS image_count,

        (
            SELECT COUNT(*)

            FROM document_attachments da

            WHERE da.incoming_id = il.id

            AND da.mime_type = 'application/pdf'

        ) AS pdf_count

    FROM incoming_letters il

    LEFT JOIN organizations o
        ON o.id = il.organization_id

    LEFT JOIN users u
        ON u.id = il.created_by

    WHERE $where

    ORDER BY il.id DESC

    LIMIT $limit OFFSET $offset
");

$stmt->execute($params);

$letters = $stmt->fetchAll(PDO::FETCH_ASSOC);


// Pagination URLs

function incomingPageUrl(int $page): string
{
    $query = $_GET;

    $query['page'] = $page;

    return 'index.php?' . http_build_query($query);
}


// Display record range

$firstRecord = $totalRecords > 0
    ? $offset + 1
    : 0;

$lastRecord = min(
    $offset + $limit,
    $totalRecords
);

$printFilters = [

    'mode' => 'filtered',

    'search' => $search,

    'organization' => $organization,

    'urgency' => $urgency,

    'confidentiality' => $confidentiality,

    'from_date' => $fromDate,

    'to_date' => $toDate

];


$filteredPrintUrl =

    'print.php?' .

    http_build_query($printFilters);
require_once __DIR__ . '/../../includes/header.php';

?>
<div class="incoming-list-page" dir="rtl">

    <!-- Page header -->

    <div class="incoming-page-header">

        <div>

            <h1>د وارده مکتوبونو مدیریت</h1>

            <p>
                د وارده مکتوبونو ثبت، لټون او مدیریت
            </p>

        </div>

        <a href="create.php"
           class="incoming-new-btn">

            <i class="fas fa-plus"></i>

            نوی مکتوب ثبتول

        </a>

    </div>


    <!-- Success and error messages -->

    <?php if ($success !== ''): ?>

        <div class="incoming-alert incoming-success">

            <?= incomingEscape($success) ?>

        </div>

    <?php endif; ?>


    <?php if ($error !== ''): ?>

        <div class="incoming-alert incoming-error">

            <?= incomingEscape($error) ?>

        </div>

    <?php endif; ?>


    <!-- Navigation -->

    <div class="incoming-navigation">

        <a href="index.php"
           class="incoming-nav-item active">

            <i class="fas fa-envelope"></i>

            فعال مکتوبونه

            <span>
                <?= (int) $stats['total_letters'] ?>
            </span>

        </a>

        <!-- Archive page will be implemented later -->

       <a href="archived.php"
   class="incoming-nav-item">

    <i class="fas fa-archive"></i>

    ارشیف شوي

    <span>

        <?= (int) $stats['archived_letters'] ?>

    </span>

</a>

    </div>


    <!-- Statistics -->

    <div class="incoming-stats">

        <div class="incoming-stat-card">

            <div class="incoming-stat-icon stat-blue">

                <i class="fas fa-envelope"></i>

            </div>

            <div>

                <p>ټول وارده مکتوبونه</p>

                <h2>
                    <?= (int) $stats['total_letters'] ?>
                </h2>

            </div>

        </div>


        <div class="incoming-stat-card">

            <div class="incoming-stat-icon stat-orange">

                <i class="fas fa-clock"></i>

            </div>

            <div>

                <p>عاجل مکتوبونه</p>

                <h2>
                    <?= (int) $stats['urgent_letters'] ?>
                </h2>

            </div>

        </div>


        <div class="incoming-stat-card">

            <div class="incoming-stat-icon stat-green">

                <i class="fas fa-paperclip"></i>

            </div>

            <div>

                <p>اړوند فایلونه</p>

                <h2>
                    <?= (int) $totalAttachments ?>
                </h2>

            </div>

        </div>


        <div class="incoming-stat-card">

            <div class="incoming-stat-icon stat-gray">

                <i class="fas fa-archive"></i>

            </div>

            <div>

                <p>ارشیف شوي مکتوبونه</p>

                <h2>
                    <?= (int) $stats['archived_letters'] ?>
                </h2>

            </div>

        </div>

    </div>


    <!-- Search and filters -->

    <!-- Master Search -->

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
                value="<?= incomingEscape($search) ?>"
                maxlength="250"
                aria-label="د مکتوبونو لټون"
                autocomplete="off">

            <?php if ($search !== ''): ?>

                <a href="index.php"
                   class="master-search-clear"
                   title="لټون پاکول"
                   aria-label="لټون پاکول">

                    <i class="fas fa-times"></i>
                </a>

            <?php endif; ?>

        </div>

        <button type="submit"
                class="master-search-button">

            <i class="fas fa-search"></i>

            لټون

        </button>

    </form>

    <?php if ($search !== ''): ?>

        <div class="master-search-results">

            د

            <strong>
                <?= incomingEscape($search) ?>
            </strong>

            لپاره

            <strong>
                <?= $totalRecords ?>
            </strong>

            مکتوبونه پیدا شول.

        </div>

    <?php endif; ?>

</div>
<!-- INCOMING PRINT TOOLBAR -->

<div class="incoming-print-toolbar">

    <div class="incoming-print-label">

        <strong>

            <i class="fas fa-print"></i>

            د مکتوبونو چاپ

        </strong>


        <small id="selectedIncomingCount">

            0 مکتوبونه انتخاب شوي

        </small>

    </div>


    <div class="incoming-print-actions">


        <!-- Print all -->

        <a
            href="print.php?mode=all"
            target="_blank"
            rel="noopener noreferrer"
            class="incoming-print-btn print-all-btn">

            <i class="fas fa-print"></i>

            ټول مکتوبونه چاپول

        </a>


        <!-- Print search results -->

        <a
            href="<?= incomingEscape(
                $filteredPrintUrl
            ) ?>"
            target="_blank"
            rel="noopener noreferrer"
            class="incoming-print-btn print-filtered-btn">

            <i class="fas fa-search"></i>

            د لټون پایلې چاپول

        </a>


        <!-- Print selected -->

        <button
            type="button"
            id="printSelectedIncoming"
            class="incoming-print-btn print-selected-btn"
            disabled>

            <i class="fas fa-check-square"></i>

            انتخاب شوي چاپول

        </button>

    </div>

</div>
    <!-- Incoming letters table -->

    <section class="incoming-table-card">

        <div class="incoming-table-heading">

            <h2>د وارده مکتوبونو لېست</h2>

            <span>

                <?= $totalRecords ?>

                مکتوبونه

            </span>

        </div>


        <div class="incoming-table-wrapper">

            <table class="incoming-table">

                <thead>

                    <tr>
<th class="incoming-checkbox-cell">

    <input
        type="checkbox"
        id="selectAllIncoming"
        class="incoming-print-checkbox"
        aria-label="ټول مکتوبونه انتخاب کړئ">

</th>
                        <th>شمېره</th>

                        <th>د ثبت ګڼه</th>

                        <th>صادره ګڼه</th>

                        <th>رسید ګڼه</th>

                        <th>موضوع</th>

                        <th>رالېږونکې اداره</th>

                        <th>د مکتوب نېټه</th>

                        <th>د ترلاسه کولو نېټه</th>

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

                            <td colspan="14">

                                <div class="incoming-empty">

                                    <i class="fas fa-inbox"></i>

                                    <h3>مکتوبونه پیدا نه شول</h3>

                                    <p>
                                        د لټون معلومات بدل کړئ
                                        یا نوی مکتوب ثبت کړئ.
                                    </p>

                                    <a href="create.php"
                                       class="incoming-new-btn">

                                        نوی مکتوب ثبتول

                                    </a>

                                </div>

                            </td>

                        </tr>

                    <?php else: ?>

                        <?php foreach ($letters as $index => $letter): ?>

                            <tr>
<td class="incoming-checkbox-cell">

    <input
        type="checkbox"
        class="incoming-letter-checkbox incoming-print-checkbox"
        value="<?= (int) $letter['id'] ?>"
        aria-label="مکتوب انتخاب کړئ">

</td>
                                <td>

                                    <?= $offset + $index + 1 ?>

                                </td>


                                <td>

                                    <span class="incoming-register-no">

                                        <?= incomingEscape(
                                            $letter['register_no']
                                        ) ?>

                                    </span>

                                </td>


                                <td>

                                    <?= incomingEscape(
                                        $letter['original_outgoing_no']
                                        ?? '—'
                                    ) ?>

                                </td>


                                <td>

                                    <?= incomingEscape(
                                        $letter['original_receipt_no']
                                        ?: '—'
                                    ) ?>

                                </td>


                                <td class="incoming-subject">

                                    <?= incomingEscape(
                                        $letter['subject']
                                    ) ?>

                                </td>


                                <td class="incoming-organization">

                                    <?= incomingEscape(
                                        $letter['organization_name']
                                        ?? '—'
                                    ) ?>

                                </td>


                                <td class="incoming-date">

                                    <?= incomingEscape(
                                        $letter['letter_date']
                                        ?? '—'
                                    ) ?>

                                </td>


                                <td class="incoming-date">

                                    <?= incomingEscape(
                                        $letter['received_date']
                                        ?? '—'
                                    ) ?>

                                </td>


                                <td class="incoming-date">

                                    <?= incomingEscape(
                                        $letter['registration_date']
                                    ) ?>

                                </td>


                                <td>

                                    <?php if (
                                        $letter['urgency'] === 'urgent'
                                    ): ?>

                                        <span class="incoming-badge badge-urgent">
                                            عاجل
                                        </span>

                                    <?php else: ?>

                                        <span class="incoming-badge badge-normal">
                                            عادي
                                        </span>

                                    <?php endif; ?>

                                </td>


                                <td>

                                    <?php if (
                                        $letter['confidentiality']
                                        === 'highly_secret'
                                    ): ?>

                                        <span class="incoming-badge badge-high-secret">
                                            ډېر محرم
                                        </span>

                                    <?php else: ?>

                                        <span class="incoming-badge badge-secret">
                                            محرم
                                        </span>

                                    <?php endif; ?>

                                </td>


                                <td>

                                    <div class="incoming-file-counts">

                                        <span class="incoming-image-count"
                                              title="عکسونه">

                                            <i class="fas fa-image"></i>

                                            <?= (int) $letter['image_count'] ?>

                                        </span>

                                        <span class="incoming-pdf-count"
                                              title="PDF فایلونه">

                                            <i class="fas fa-file-pdf"></i>

                                            <?= (int) $letter['pdf_count'] ?>

                                        </span>

                                    </div>

                                </td>


                                <td>

                                    <div class="incoming-row-actions">

                                      <a
    href="print.php?mode=single&amp;id=<?= (int) $letter['id'] ?>"
    target="_blank"
    rel="noopener noreferrer"
    class="incoming-single-print-btn"
    title="مکتوب چاپول">

    <i class="fas fa-print"></i>

    چاپ

</a>

                                        <a href="view.php?id=<?= (int) $letter['id'] ?>"
   class="incoming-view-btn"
   title="د مکتوب بشپړ معلومات">

    <i class="fas fa-eye"></i>

    کتل

</a>

                                        <!-- Enabled after implementing edit.php -->

                                      <a href="edit.php?id=<?= (int) $letter['id'] ?>"
   class="incoming-edit-btn"
   title="د مکتوب سمون">

    <i class="fas fa-edit"></i>

    سمون

</a>
<form
    method="POST"
    action="archive.php"
    class="archive-action-form"
    data-confirm-action="archive"
    data-document="<?= incomingEscape(
        $letter['subject']
    ) ?>">

    <input
        type="hidden"
        name="csrf_token"
        value="<?= incomingEscape(csrfToken()) ?>">

    <input
        type="hidden"
        name="id"
        value="<?= (int) $letter['id'] ?>">

    <button
        type="submit"
        class="incoming-archive-btn">

        <i class="fas fa-archive"></i>

        ارشیف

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

        <div class="incoming-pagination">

            <div class="incoming-pagination-info">

                له <?= $totalRecords ?> مکتوبونو څخه

                <?= $firstRecord ?> تر <?= $lastRecord ?>

            </div>


            <?php if ($totalPages > 1): ?>

                <div class="incoming-pagination-links">

                    <?php if ($page > 1): ?>

                        <a href="<?= incomingEscape(
                            incomingPageUrl($page - 1)
                        ) ?>">

                            مخکینی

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
                        $p = $startPage;
                        $p <= $endPage;
                        $p++
                    ): ?>

                        <a href="<?= incomingEscape(
                            incomingPageUrl($p)
                        ) ?>"
                           class="<?= $p === $page
                               ? 'active' : '' ?>">

                            <?= $p ?>

                        </a>

                    <?php endfor; ?>


                    <?php if ($page < $totalPages): ?>

                        <a href="<?= incomingEscape(
                            incomingPageUrl($page + 1)
                        ) ?>">

                            راتلونکی

                        </a>

                    <?php endif; ?>

                </div>

            <?php endif; ?>

        </div>

    </section>

</div>
<script
    src="<?= BASE_URL ?>/assets/js/incoming-print.js?v=1"
    defer>
</script>
<?php

require_once __DIR__ . '/../../includes/footer.php';

?>