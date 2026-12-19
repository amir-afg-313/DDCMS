<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();

header('Cache-Control: private, no-store');

function printEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function printValidDate(string $date): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $date);

    return $d && $d->format('Y-m-d') === $date;
}

// Print mode

$mode = cleanInput($_GET['mode'] ?? 'all');

if (!in_array(
    $mode,
    ['all', 'filtered', 'selected', 'single'],
    true
)) {
    http_response_code(400);
    exit('د چاپ ډول ناسم دی.');
}

$conditions = [
    'ol.deleted_at IS NULL'
];

$params = [];

$reportTitle = 'د صادره مکتوبونو راپور';

// ======================================
// SINGLE LETTER
// ======================================

if ($mode === 'single') {

    $id = filter_var(
        $_GET['id'] ?? '',
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if (!$id) {
        http_response_code(400);
        exit('د مکتوب ګڼه ناسمه ده.');
    }

    $conditions[] = 'ol.id = ?';

    $params[] = $id;
}

// ======================================
// SELECTED LETTERS
// ======================================

if ($mode === 'selected') {

    $rawIds = $_GET['ids'] ?? [];

    if (!is_array($rawIds)) {
        http_response_code(400);
        exit('د مکتوبونو معلومات ناسم دي.');
    }

    $ids = [];

    foreach ($rawIds as $rawId) {

        $id = filter_var(
            $rawId,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($id) {
            $ids[] = $id;
        }
    }

    $ids = array_values(array_unique($ids));

    if (empty($ids) || count($ids) > 500) {
        http_response_code(400);
        exit('مکتوبونه په سمه توګه انتخاب کړئ.');
    }

    $placeholders = implode(
        ',',
        array_fill(0, count($ids), '?')
    );

    $conditions[] = "ol.id IN ($placeholders)";

    $params = array_merge($params, $ids);

    $reportTitle = 'د انتخاب شویو مکتوبونو راپور';
}

// ======================================
// FILTERED LETTERS
// ======================================

$fromDate = '';
$toDate = '';

if ($mode === 'filtered') {

    $search = cleanInput($_GET['search'] ?? '');

    $urgency = cleanInput($_GET['urgency'] ?? '');

    $confidentiality = cleanInput(
        $_GET['confidentiality'] ?? ''
    );

    $organization = cleanInput(
        $_GET['organization'] ?? ''
    );

    $fromDate = cleanInput($_GET['from_date'] ?? '');

    $toDate = cleanInput($_GET['to_date'] ?? '');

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
                    OR r.recipient_name LIKE ?
                    OR o.organization_name LIKE ?
                )
            )
        )";

        $params = array_merge(
            $params,
            array_fill(0, 7, '%' . $search . '%')
        );
    }

    if (in_array(
        $urgency,
        ['normal', 'urgent'],
        true
    )) {

        $conditions[] = 'ol.urgency = ?';

        $params[] = $urgency;
    }

    if (in_array(
        $confidentiality,
        ['secret', 'highly_secret'],
        true
    )) {

        $conditions[] = 'ol.confidentiality = ?';

        $params[] = $confidentiality;
    }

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

    if (printValidDate($fromDate)) {

        $conditions[] = 'ol.registration_date >= ?';

        $params[] = $fromDate;
    }

    if (printValidDate($toDate)) {

        $conditions[] = 'ol.registration_date <= ?';

        $params[] = $toDate;
    }

    $reportTitle = 'د صادره مکتوبونو فلټر شوی راپور';
}

// ======================================
// LOAD DOCUMENTS AND ORGANIZATIONS
// ======================================

$where = implode(' AND ', $conditions);

$stmt = $pdo->prepare("
    SELECT
        ol.id,
        ol.outgoing_no,
        ol.subject,
        ol.letter_date,
        ol.page_count,

        r.id AS recipient_id,

        o.organization_name

    FROM outgoing_letters ol

    LEFT JOIN outgoing_recipients r
        ON r.outgoing_id = ol.id

    LEFT JOIN organizations o
        ON o.id = r.organization_id

    WHERE $where

    ORDER BY
        ol.letter_date ASC,
        ol.id ASC,
        r.id ASC
");

$stmt->execute($params);

$letters = [];

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

    $id = $row['id'];

    if (!isset($letters[$id])) {

        $letters[$id] = [
            'outgoing_no' => $row['outgoing_no'],
            'subject' => $row['subject'],
            'letter_date' => $row['letter_date'],
            'page_count' => $row['page_count'],
            'organizations' => []
        ];
    }

    if ($row['recipient_id'] !== null) {

        $letters[$id]['organizations'][] =
            $row['organization_name']
            ?? 'نامعلومه اداره';
    }
}

$totalLetters = count($letters);

$totalPages = array_sum(
    array_column($letters, 'page_count')
);

$reportDate = (
    new DateTime(
        'now',
        new DateTimeZone('Asia/Kabul')
    )
)->format('Y-m-d');

?>
<!DOCTYPE html>

<html lang="ps" dir="rtl">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title><?= printEscape($reportTitle) ?></title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/print.css">

</head>

<body>

    <!-- Print Toolbar -->

    <div class="print-toolbar">

        <div class="toolbar-information">

            <h2>د چاپ مخکتنه</h2>

            <p>
                <?= $totalLetters ?> مکتوبونه |
                A4 Landscape
            </p>

        </div>

        <div class="toolbar-actions">

            <a href="index.php"
               class="print-back-btn">

                بېرته لېست ته

            </a>

            <?php if ($totalLetters > 0): ?>

               <button type="button"
        id="printReportBtn"
        class="print-button">

    چاپول

</button>

<button type="button"
        id="savePdfBtn"
        class="save-pdf-button">

    PDF ذخیره کول

</button>

            <?php endif; ?>

        </div>

    </div>


    <!-- Printable Paper -->

    <main class="print-paper" id="printReport">

        <!-- Official Header -->

        <header class="report-header">

    <div class="report-bismillah">
        بسم الله الرحمن الرحیم
    </div>

    <h1>څلورمی امنیتي حوزه آمریت</h1>

    <h2>دفتر آمریت</h2>

    <h3>د صادره مکتوبونو راپور</h3>

</header>


        <!-- Report Information -->

        <div class="report-information">

            <div>

                د راپور نېټه:

                <strong>
                    <?= printEscape($reportDate) ?>
                </strong>

            </div>

            <div>

                ټول مکتوبونه:

                <strong><?= $totalLetters ?></strong>

            </div>

        </div>


        <?php if (
            printValidDate($fromDate) ||
            printValidDate($toDate)
        ): ?>

            <div class="report-period">

                د ثبت نېټې موده:

                <?= printValidDate($fromDate)
                    ? printEscape($fromDate)
                    : '—' ?>

                څخه تر

                <?= printValidDate($toDate)
                    ? printEscape($toDate)
                    : '—' ?>

            </div>

        <?php endif; ?>


        <!-- Main Report Table -->

        <table class="report-table" dir="rtl">

            <colgroup>

                <col style="width:5%">
                <col style="width:10%">
                <col style="width:30%">
                <col style="width:35%">
                <col style="width:13%">
                <col style="width:7%">

            </colgroup>

            <thead>

                <tr>

                    <th>شماره</th>

                    <th>صادره ګڼه</th>

                    <th>موضوع</th>

                    <th>ادارو شمېر او نومونه</th>

                    <th>مکتوب نېټه</th>

                    <th>پاڼو شمېر</th>

                </tr>

            </thead>

            <tbody>

                <?php if (empty($letters)): ?>

                    <tr>

                        <td colspan="6"
                            class="empty-report">

                            د چاپ لپاره مکتوبونه پیدا نه شول.

                        </td>

                    </tr>

                <?php endif; ?>


                <?php $number = 1; ?>

                <?php foreach ($letters as $letter): ?>

                    <tr>

                        <td class="center-cell">

                            <?= $number++ ?>

                        </td>

                        <td class="center-cell">

                            <?= printEscape(
                                $letter['outgoing_no']
                                ?? '—'
                            ) ?>

                        </td>

                        <td class="subject-cell">

                            <?= printEscape(
                                $letter['subject']
                            ) ?>

                        </td>

                        <td class="organizations-cell">

                            <strong class="organization-count">

                                <?= count(
                                    $letter['organizations']
                                ) ?> ادارې:

                            </strong>

                            <?= printEscape(
                                implode(
                                    '، ',
                                    $letter['organizations']
                                )
                            ) ?>

                        </td>

                        <td class="center-cell date-cell">

                            <?= printEscape(
                                $letter['letter_date']
                                ?? '—'
                            ) ?>

                        </td>

                        <td class="center-cell">

                            <?= (int) $letter['page_count'] ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>


        <!-- Report Totals -->

        <div class="report-totals">

            <div>

                ټول مکتوبونه:

                <strong><?= $totalLetters ?></strong>

            </div>

            <div>

                ټولې پاڼې:

                <strong><?= $totalPages ?></strong>

            </div>

        </div>


        <!-- Signature -->

        <div class="report-signature">

            <div class="signature-block">

                <strong>د مدیر لاسلیک</strong>

                <div class="signature-line"></div>

            </div>

        </div>


        <!-- Report Footer -->

        <footer class="report-footer">

            DDCMS — د اسنادو او مکاتباتو مدیریت سیستم

        </footer>

    </main>


    <script>

const printReportBtn = document.getElementById("printReportBtn");
const savePdfBtn = document.getElementById("savePdfBtn");

// Print report
if (printReportBtn) {

    printReportBtn.addEventListener("click", function () {

        window.print();

    });

}

// Download PDF
if (savePdfBtn) {

    savePdfBtn.addEventListener("click", async function () {

        const report = document.getElementById("printReport");

        if (!report || typeof html2pdf === "undefined") {

            alert("د PDF جوړولو فایل پیدا نه شو.");

            return;
        }

        const originalText = savePdfBtn.textContent;

        savePdfBtn.disabled = true;
        savePdfBtn.textContent = "PDF جوړېږي...";

        const date = new Date().toISOString().slice(0, 10);

        const options = {

            margin: 12,

            filename: "Outgoing_Report_" + date + ".pdf",

            image: {
                type: "jpeg",
                quality: 0.98
            },

            html2canvas: {
                scale: 2,
                useCORS: true,
                backgroundColor: "#ffffff"
            },

            jsPDF: {
                unit: "mm",
                format: "a4",
                orientation: "landscape"
            },

            pagebreak: {
                mode: ["css", "legacy"],
                avoid: ["tr", ".report-signature"]
            }

        };

        report.classList.add("pdf-export-mode");

        try {

            if (document.fonts) {
                await document.fonts.ready;
            }

            await html2pdf()
                .set(options)
                .from(report)
                .save();

        } catch (error) {

            console.error(error);

            alert("د PDF جوړولو پر مهال ستونزه رامنځته شوه.");

        } finally {

            report.classList.remove("pdf-export-mode");

            savePdfBtn.disabled = false;

            savePdfBtn.textContent = originalText;

        }

    });

}



</script>

<script src="<?= BASE_URL ?>/assets/js/html2pdf.bundle.min.js"></script>
</body>

</html>