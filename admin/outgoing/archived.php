<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();

$page_title = "د صادره مکتوبونو ارشیف";

$success = $_SESSION['success'] ?? '';
$error = $_SESSION['error'] ?? '';

unset(
    $_SESSION['success'],
    $_SESSION['error']
);

function archiveEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

$search = cleanInput($_GET['search'] ?? '');

$page = max(
    1,
    (int) ($_GET['page'] ?? 1)
);

$limit = 10;

$conditions = [
    "ol.deleted_at IS NOT NULL"
];

$params = [];

// Search archived documents

if ($search !== '') {

    $conditions[] = "(
        ol.register_no LIKE ?
        OR ol.outgoing_no LIKE ?
        OR ol.subject LIKE ?
        OR ol.file_no LIKE ?
        OR EXISTS (
            SELECT 1
            FROM outgoing_recipients r
            LEFT JOIN organizations o
                ON o.id = r.organization_id
            WHERE r.outgoing_id = ol.id
            AND (
                r.receipt_no LIKE ?
                OR o.organization_name LIKE ?
            )
        )
    )";

    $params = array_fill(
        0,
        6,
        '%' . $search . '%'
    );
}

$where = implode(' AND ', $conditions);

// Statistics

$stats = $pdo->query("
    SELECT
        COUNT(
            CASE WHEN deleted_at IS NULL
            THEN 1 END
        ) AS active_count,

        COUNT(
            CASE WHEN deleted_at IS NOT NULL
            THEN 1 END
        ) AS archived_count

    FROM outgoing_letters
")->fetch(PDO::FETCH_ASSOC);

// Count filtered records

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM outgoing_letters ol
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

// Load archived letters

$stmt = $pdo->prepare("
    SELECT
        ol.*,

        u.full_name AS archived_by_name,

        (
            SELECT COUNT(*)
            FROM outgoing_recipients r
            WHERE r.outgoing_id = ol.id
        ) AS recipient_count,

        (
            SELECT COUNT(*)
            FROM document_attachments da
            WHERE da.outgoing_id = ol.id
        ) AS attachment_count

    FROM outgoing_letters ol

    LEFT JOIN users u
        ON u.id = ol.deleted_by

    WHERE $where

    ORDER BY ol.deleted_at DESC, ol.id DESC

    LIMIT $limit OFFSET $offset
");

$stmt->execute($params);

$letters = $stmt->fetchAll(PDO::FETCH_ASSOC);

function archivedPageUrl(int $page): string
{
    return '?' . http_build_query([
        'search' => $_GET['search'] ?? '',
        'page' => $page
    ]);
}

require_once BASE_PATH . '/includes/header.php';

?>

<div class="outgoing-page archive-page" dir="rtl">

    <!-- Messages -->

    <?php if ($success !== ''): ?>

        <div class="document-alert alert-success">

            <?= archiveEscape($success) ?>

        </div>

    <?php endif; ?>

    <?php if ($error !== ''): ?>

        <div class="document-alert alert-error">

            <?= archiveEscape($error) ?>

        </div>

    <?php endif; ?>


    <!-- Page Heading -->

    <div class="outgoing-page-heading">

        <div>

            <h1>د صادره مکتوبونو ارشیف</h1>

            <p>
                د ارشیف شویو مکتوبونو کتنه او بېرته راګرځول
            </p>

        </div>

        <a href="index.php"
           class="outgoing-btn outgoing-btn-light">

            فعال مکتوبونه

        </a>

    </div>


    <!-- Navigation -->

    <div class="archive-navigation">

        <a href="index.php"
           class="archive-nav-link">

            فعال مکتوبونه

            <span>
                <?= (int) $stats['active_count'] ?>
            </span>

        </a>

        <a href="archived.php"
           class="archive-nav-link active">

            ارشیف شوي مکتوبونه

            <span>
                <?= (int) $stats['archived_count'] ?>
            </span>

        </a>

    </div>


    <!-- Archive Information -->

    <div class="archive-banner">

        <div class="archive-banner-icon">

            📁

        </div>

        <div class="archive-banner-content">

            <span>د ارشیف شویو مکتوبونو شمېر</span>

            <h2>

                <?= number_format(
                    $stats['archived_count']
                ) ?>

            </h2>

            <p>
                ټول ارشیف شوي معلومات او اسناد خوندي دي.
            </p>

        </div>

    </div>


    <!-- Search -->

    <div class="outgoing-panel">

        <div class="outgoing-panel-heading">

            <h3>په ارشیف کې لټون</h3>

        </div>

        <form method="GET"
              class="archive-search-form">

            <input type="search"
                   name="search"
                   placeholder="ثبت، صادره، رسید ګڼه یا موضوع..."
                   value="<?= archiveEscape($search) ?>">

            <button type="submit"
                    class="outgoing-btn outgoing-btn-primary">

                لټون

            </button>

            <a href="archived.php"
               class="outgoing-btn outgoing-btn-light">

                پاکول

            </a>

        </form>

    </div>


    <!-- Archived Documents Table -->

    <div class="outgoing-panel">

        <div class="outgoing-table-heading">

            <div>

                <h3>ارشیف شوي مکتوبونه</h3>

                <p>د ټولو غیرفعالو مکتوبونو لېست</p>

            </div>

            <span class="outgoing-result-count">

                <?= $totalRecords ?> مکتوبونه

            </span>

        </div>


        <div class="outgoing-table-responsive">

            <table class="outgoing-table archive-table">

                <thead>

                    <tr>
<th class="print-checkbox-cell">
    <input type="checkbox"
           id="selectAllLetters"
           class="print-checkbox">
</th>
                        <th>شمېره</th>
                        <th>ثبت ګڼه</th>
                        <th>صادرې ګڼه</th>
                        <th>موضوع</th>
                        <th>ادارې</th>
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

                                <div class="outgoing-empty">

                                    <div>📂</div>

                                    <h3>
                                        ارشیف شوی مکتوب پیدا نه شو
                                    </h3>

                                    <p>
                                        د لټون معلومات بدل کړئ.
                                    </p>

                                </div>

                            </td>

                        </tr>

                    <?php endif; ?>


                    <?php foreach ($letters as $index => $letter): ?>

                        <tr>
                           <td class="print-checkbox-cell">

    <input type="checkbox"
           class="letter-print-checkbox print-checkbox"
           value="<?= (int) $letter['id'] ?>">

</td>

                            <td>

                                <?= $offset + $index + 1 ?>

                            </td>

                            <td class="outgoing-register-number">

                                <?= archiveEscape(
                                    $letter['register_no']
                                ) ?>

                            </td>

                            <td>

                                <?= archiveEscape(
                                    $letter['outgoing_no']
                                ) ?>

                            </td>

                            <td class="outgoing-subject">

                                <?= archiveEscape(
                                    $letter['subject']
                                ) ?>

                            </td>

                            <td>

                                <?= (int) $letter['recipient_count'] ?>

                            </td>

                            <td>

                                <?= (int) $letter['attachment_count'] ?>

                            </td>

                            <td class="outgoing-date">

                                <?= archiveEscape(
                                    $letter['deleted_at']
                                ) ?>

                            </td>

                            <td>

                                <?= archiveEscape(
                                    $letter['archived_by_name']
                                    ?? '—'
                                ) ?>

                            </td>

                            <td>

                                <div class="outgoing-row-actions">

                                    <a href="view.php?id=<?= (int) $letter['id'] ?>"
                                       class="outgoing-action action-view">

                                        کتنه

                                    </a>

                                    <form method="POST"
                                          action="restore.php"
                                          class="archive-action-form"
                                          data-confirm-action="restore"
                                          data-document="<?= archiveEscape(
                                              $letter['subject']
                                          ) ?>">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= archiveEscape(
                                                   csrfToken()
                                               ) ?>">

                                        <input type="hidden"
                                               name="id"
                                               value="<?= (int) $letter['id'] ?>">

                                        <button type="submit"
                                                class="restore-row-btn">

                                            بېرته راګرځول

                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>


        <!-- Pagination -->

        <div class="outgoing-pagination">

            <div class="outgoing-pagination-info">

                ټول <?= $totalRecords ?> مکتوبونه

            </div>

            <div class="outgoing-page-links">

                <?php if ($page > 1): ?>

                    <a href="<?= archiveEscape(
                        archivedPageUrl($page - 1)
                    ) ?>">

                        مخکینۍ

                    </a>

                <?php endif; ?>

                <?php for (
                    $i = max(1, $page - 2);
                    $i <= min($totalPages, $page + 2);
                    $i++
                ): ?>

                    <a href="<?= archiveEscape(
                        archivedPageUrl($i)
                    ) ?>"

                       class="<?= $page === $i
                           ? 'active' : '' ?>">

                        <?= $i ?>

                    </a>

                <?php endfor; ?>

                <?php if ($page < $totalPages): ?>

                    <a href="<?= archiveEscape(
                        archivedPageUrl($page + 1)
                    ) ?>">

                        راتلونکې

                    </a>

                <?php endif; ?>

            </div>

        </div>

    </div>

</div>

<?php

require_once BASE_PATH . '/includes/footer.php';

?>