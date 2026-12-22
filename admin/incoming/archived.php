<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();

$page_title = 'د وارده مکتوبونو ارشیف';


// Escape output

function incomingArchiveEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}


// Flash messages

$success = $_SESSION['incoming_success'] ?? '';

$error = $_SESSION['incoming_error'] ?? '';

unset(

    $_SESSION['incoming_success'],

    $_SESSION['incoming_error']

);


// Search

$search = isset($_GET['search'])
    && is_string($_GET['search'])

    ? trim($_GET['search'])

    : '';


// Pagination

$page = isset($_GET['page'])
    && is_string($_GET['page'])

    ? max(1, (int) $_GET['page'])

    : 1;

$limit = 10;


// Statistics

$stats = $pdo->query("
    SELECT

        COUNT(
            CASE
                WHEN deleted_at IS NULL
                THEN 1
            END
        ) AS active_count,

        COUNT(
            CASE
                WHEN deleted_at IS NOT NULL
                THEN 1
            END
        ) AS archived_count

    FROM incoming_letters

")->fetch(PDO::FETCH_ASSOC);


// Archived records only

$conditions = [

    'il.deleted_at IS NOT NULL'

];

$params = [];


// Master Search

buildIncomingMasterSearch(

    $search,

    $conditions,

    $params

);


$where = implode(
    ' AND ',
    $conditions
);


// Count matching records

$stmt = $pdo->prepare("
    SELECT COUNT(*)

    FROM incoming_letters il

    LEFT JOIN organizations o
        ON o.id = il.organization_id

    WHERE $where
");

$stmt->execute($params);

$totalRecords = (int) $stmt->fetchColumn();

$totalPages = max(

    1,

    (int) ceil($totalRecords / $limit)

);

$page = min(
    $page,
    $totalPages
);

$offset = ($page - 1) * $limit;


// Retrieve archived documents

$stmt = $pdo->prepare("
    SELECT

        il.*,

        o.organization_name,

        u.full_name AS archived_by_name,

        (

            SELECT COUNT(*)

            FROM document_attachments da

            WHERE da.incoming_id = il.id

        ) AS attachment_count

    FROM incoming_letters il

    LEFT JOIN organizations o
        ON o.id = il.organization_id

    LEFT JOIN users u
        ON u.id = il.deleted_by

    WHERE $where

    ORDER BY

        il.deleted_at DESC,

        il.id DESC

    LIMIT $limit OFFSET $offset
");

$stmt->execute($params);

$letters = $stmt->fetchAll(PDO::FETCH_ASSOC);


// Pagination URLs

function incomingArchivePageUrl(
    int $page,
    string $search
): string {

    return 'archived.php?' . http_build_query([

        'search' => $search,

        'page' => $page

    ]);
}


$firstRecord = $totalRecords > 0
    ? $offset + 1
    : 0;

$lastRecord = min(

    $offset + $limit,

    $totalRecords

);


require_once __DIR__ . '/../../includes/header.php';

?>
<div class="incoming-list-page incoming-archive-page"
     dir="rtl">


    <!-- Page header -->

    <div class="incoming-page-header">

        <div>

            <h1>د وارده مکتوبونو ارشیف</h1>

            <p>

                د ارشیف شویو مکتوبونو کتل،
                لټون او بېرته فعالول

            </p>

        </div>

        <a href="index.php"
           class="incoming-reset-btn">

            <i class="fas fa-arrow-right"></i>

            فعال مکتوبونه

        </a>

    </div>


    <!-- Flash messages -->

    <?php if ($success !== ''): ?>

        <div class="incoming-alert incoming-success">

            <?= incomingArchiveEscape($success) ?>

        </div>

    <?php endif; ?>


    <?php if ($error !== ''): ?>

        <div class="incoming-alert incoming-error">

            <?= incomingArchiveEscape($error) ?>

        </div>

    <?php endif; ?>


    <!-- Navigation -->

    <div class="incoming-navigation">

        <a href="index.php"
           class="incoming-nav-item">

            <i class="fas fa-envelope"></i>

            فعال مکتوبونه

            <span>

                <?= (int) $stats['active_count'] ?>

            </span>

        </a>


        <a href="archived.php"
           class="incoming-nav-item active">

            <i class="fas fa-archive"></i>

            ارشیف شوي

            <span>

                <?= (int) $stats['archived_count'] ?>

            </span>

        </a>

    </div>


    <!-- Archive banner -->

    <div class="incoming-archive-banner">

        <div class="incoming-archive-icon">

            <i class="fas fa-archive"></i>

        </div>

        <div>

            <h2>

                <?= (int) $stats['archived_count'] ?>

            </h2>

            <strong>ارشیف شوي مکتوبونه</strong>

            <p>

                ارشیف شوي مکتوبونه او اړوند فایلونه
                په سیسټم کې خوندي پاتې کېږي.

            </p>

        </div>

    </div>


    <!-- Master Search -->

    <div class="master-search-container">

        <form method="GET"
              action="archived.php"
              class="master-search-form">

            <div class="master-search-input-wrapper">

                <i class="fas fa-search master-search-icon"></i>

                <input
                    type="search"
                    name="search"
                    class="master-search-input"
                    placeholder="په ارشیف شویو مکتوبونو کې لټون..."
                    value="<?= incomingArchiveEscape($search) ?>"
                    maxlength="250"
                    autocomplete="off"
                    aria-label="د ارشیف شویو مکتوبونو لټون">


                <?php if ($search !== ''): ?>

                    <a href="archived.php"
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

                    <?= incomingArchiveEscape($search) ?>

                </strong>

                لپاره

                <strong>

                    <?= $totalRecords ?>

                </strong>

                مکتوبونه پیدا شول.

            </div>

        <?php endif; ?>

    </div>


    <!-- Archived documents table -->

    <section class="incoming-table-card">

        <div class="incoming-table-heading">

            <h2>د ارشیف شویو مکتوبونو لېست</h2>

            <span>

                <?= $totalRecords ?> مکتوبونه

            </span>

        </div>


        <div class="incoming-table-wrapper">

            <table class="incoming-table incoming-archived-table">

                <thead>

                    <tr>

                        <th>شمېره</th>

                        <th>د ثبت ګڼه</th>

                        <th>صادره ګڼه</th>

                        <th>موضوع</th>

                        <th>رالېږونکې اداره</th>

                        <th>فایلونه</th>

                        <th>د ارشیف نېټه</th>

                        <th>ارشیف کوونکی</th>

                        <th>عملیات</th>

                    </tr>

                </thead>


                <tbody>

                    <?php if (empty($letters)): ?>

                        <tr>

                            <td colspan="9">

                                <div class="incoming-empty">

                                    <i class="fas fa-archive"></i>

                                    <h3>

                                        ارشیف شوي مکتوبونه
                                        پیدا نه شول

                                    </h3>

                                    <p>

                                        د لټون معلومات بدل کړئ.

                                    </p>

                                </div>

                            </td>

                        </tr>

                    <?php else: ?>

                        <?php foreach (
                            $letters as $index => $letter
                        ): ?>

                            <tr>

                                <td>

                                    <?= $offset + $index + 1 ?>

                                </td>


                                <td>

                                    <span class="incoming-register-no">

                                        <?= incomingArchiveEscape(
                                            $letter['register_no']
                                        ) ?>

                                    </span>

                                </td>


                                <td>

                                    <?= incomingArchiveEscape(
                                        $letter['original_outgoing_no']
                                        ?? '—'
                                    ) ?>

                                </td>


                                <td class="incoming-subject">

                                    <?= incomingArchiveEscape(
                                        $letter['subject']
                                    ) ?>

                                </td>


                                <td class="incoming-organization">

                                    <?= incomingArchiveEscape(
                                        $letter['organization_name']
                                        ?? '—'
                                    ) ?>

                                </td>


                                <td>

                                    <span class="incoming-image-count">

                                        <i class="fas fa-paperclip"></i>

                                        <?= (int) $letter['attachment_count'] ?>

                                    </span>

                                </td>


                                <td class="incoming-date">

                                    <?= incomingArchiveEscape(
                                        $letter['deleted_at']
                                    ) ?>

                                </td>


                                <td>

                                    <?= incomingArchiveEscape(
                                        $letter['archived_by_name']
                                        ?? '—'
                                    ) ?>

                                </td>


                                <td>

                                    <div class="incoming-row-actions">


                                        <!-- View -->

                                        <a
                                            href="view.php?id=<?= (int) $letter['id'] ?>"
                                            class="incoming-view-btn">

                                            <i class="fas fa-eye"></i>

                                            کتل

                                        </a>


                                        <!-- Restore -->

                                        <form
                                            method="POST"
                                            action="restore.php"
                                            class="archive-action-form"
                                            data-confirm-action="restore"
                                            data-document="<?= incomingArchiveEscape(
                                                $letter['subject']
                                            ) ?>">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= incomingArchiveEscape(
                                                    csrfToken()
                                                ) ?>">

                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?= (int) $letter['id'] ?>">

                                            <button
                                                type="submit"
                                                class="incoming-restore-btn">

                                                <i class="fas fa-undo"></i>

                                                بېرته فعالول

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

                <?= $firstRecord ?>

                تر <?= $lastRecord ?>

            </div>


            <?php if ($totalPages > 1): ?>

                <div class="incoming-pagination-links">

                    <?php if ($page > 1): ?>

                        <a href="<?= incomingArchiveEscape(
                            incomingArchivePageUrl(
                                $page - 1,
                                $search
                            )
                        ) ?>">

                            مخکینی

                        </a>

                    <?php endif; ?>


                    <?php

                    $startPage = max(
                        1,
                        $page - 2
                    );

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

                        <a href="<?= incomingArchiveEscape(
                            incomingArchivePageUrl(
                                $p,
                                $search
                            )
                        ) ?>"
                           class="<?= $p === $page
                               ? 'active'
                               : '' ?>">

                            <?= $p ?>

                        </a>

                    <?php endfor; ?>


                    <?php if ($page < $totalPages): ?>

                        <a href="<?= incomingArchiveEscape(
                            incomingArchivePageUrl(
                                $page + 1,
                                $search
                            )
                        ) ?>">

                            راتلونکی

                        </a>

                    <?php endif; ?>

                </div>

            <?php endif; ?>

        </div>

    </section>

</div>

<?php

require_once __DIR__ . '/../../includes/footer.php';

?>