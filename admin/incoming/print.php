<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();

header('Cache-Control: private, no-store');


// ========================================
// HELPER FUNCTIONS
// ========================================

function incomingPrintEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}


function incomingPrintValue($value): string
{
    if ($value === null || trim((string) $value) === '') {
        return '—';
    }

    return incomingPrintEscape($value);
}


function incomingPrintGet(string $key): string
{
    return isset($_GET[$key])
        && is_string($_GET[$key])

        ? trim($_GET[$key])

        : '';
}


function incomingPrintValidDate(string $date): bool
{
    $parsed = DateTime::createFromFormat(
        '!Y-m-d',
        $date
    );

    return $parsed &&
        $parsed->format('Y-m-d') === $date;
}


// ========================================
// PRINT MODE
// ========================================

$mode = incomingPrintGet('mode');

if ($mode === '') {
    $mode = 'all';
}

$allowedModes = [

    'all',

    'filtered',

    'selected',

    'single'

];

if (!in_array($mode, $allowedModes, true)) {

    http_response_code(400);

    exit('Invalid print mode.');
}


// Active letters only

$conditions = [

    'il.deleted_at IS NULL'

];

$params = [];

$search = '';

$reportMode = 'ټول فعال مکتوبونه';


// ========================================
// SINGLE LETTER
// ========================================

if ($mode === 'single') {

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

        http_response_code(400);

        exit('Invalid document ID.');
    }

    $conditions[] = 'il.id = ?';

    $params[] = $id;

    $reportMode = 'یو مکتوب';
}


// ========================================
// SELECTED LETTERS
// ========================================

if ($mode === 'selected') {

    $rawIds = $_GET['ids'] ?? [];

    if (
        !is_array($rawIds) ||
        count($rawIds) > 500
    ) {

        http_response_code(400);

        exit('Invalid document selection.');
    }


    $ids = [];

    foreach ($rawIds as $rawId) {

        if (!is_string($rawId)) {
            continue;
        }

        $validId = filter_var(

            $rawId,

            FILTER_VALIDATE_INT,

            [
                'options' => [
                    'min_range' => 1
                ]
            ]

        );

        if ($validId !== false) {

            $ids[] = $validId;
        }
    }


    $ids = array_values(
        array_unique($ids)
    );


    if (empty($ids)) {

        http_response_code(400);

        exit('No documents selected.');
    }


    $placeholders = implode(

        ',',

        array_fill(
            0,
            count($ids),
            '?'
        )

    );


    $conditions[] =
        "il.id IN ($placeholders)";


    foreach ($ids as $id) {

        $params[] = $id;
    }


    $reportMode = 'انتخاب شوي مکتوبونه';
}


// ========================================
// MASTER SEARCH RESULTS
// ========================================

if ($mode === 'filtered') {

    $search = incomingPrintGet('search');


    buildIncomingMasterSearch(

        $search,

        $conditions,

        $params

    );


    // Preserve existing optional filters

    $organization =
        incomingPrintGet('organization');

    $urgency =
        incomingPrintGet('urgency');

    $confidentiality =
        incomingPrintGet('confidentiality');

    $fromDate =
        incomingPrintGet('from_date');

    $toDate =
        incomingPrintGet('to_date');


    if (
        $organization !== '' &&
        ctype_digit($organization)
    ) {

        $conditions[] =
            'il.organization_id = ?';

        $params[] = $organization;
    }


    if (in_array(
        $urgency,
        ['normal', 'urgent'],
        true
    )) {

        $conditions[] = 'il.urgency = ?';

        $params[] = $urgency;
    }


    if (in_array(
        $confidentiality,
        ['secret', 'highly_secret'],
        true
    )) {

        $conditions[] =
            'il.confidentiality = ?';

        $params[] = $confidentiality;
    }


    if (
        $fromDate !== '' &&
        incomingPrintValidDate($fromDate)
    ) {

        $conditions[] =
            'il.registration_date >= ?';

        $params[] = $fromDate;
    }


    if (
        $toDate !== '' &&
        incomingPrintValidDate($toDate)
    ) {

        $conditions[] =
            'il.registration_date <= ?';

        $params[] = $toDate;
    }


    $reportMode = 'د لټون پایلې';
}


// ========================================
// RETRIEVE DOCUMENTS
// ========================================

$where = implode(

    ' AND ',

    $conditions

);


$stmt = $pdo->prepare("
    SELECT

        il.id,

        il.register_no,

        il.original_outgoing_no,

        il.subject,

        il.letter_date,

        il.received_date,

        il.registration_date,

        il.page_count,

        o.organization_name

    FROM incoming_letters il

    LEFT JOIN organizations o
        ON o.id = il.organization_id

    WHERE $where

    ORDER BY

        il.received_date ASC,

        il.id ASC
");


$stmt->execute($params);


$letters = $stmt->fetchAll(
    PDO::FETCH_ASSOC
);


// ========================================
// REPORT STATISTICS
// ========================================

$totalLetters = count($letters);


$totalPages = array_sum(

    array_column(
        $letters,
        'page_count'
    )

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

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>د وارده مکتوبونو راپور</title>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/fontawesome/css/all.min.css">
    <link
        rel="stylesheet"
        href="<?= BASE_URL ?>/assets/css/print.css">

</head>

<body>


    <!-- Print toolbar -->

    <div class="print-toolbar">

        <a href="index.php"
           class="print-action-btn">

            بېرته لېست ته

        </a>


        <?php if ($totalLetters > 0): ?>

            <button
                type="button"
                id="printReportBtn"
                class="print-action-btn">

                راپور چاپول

            </button>


            <button
                type="button"
                id="savePdfBtn"
                class="print-action-btn">

                PDF ډاونلوډ

            </button>

        <?php endif; ?>

    </div>


    <!-- Printable report -->

    <main
        class="print-paper incoming-print-paper"
        id="printReport"
        dir="rtl">


        <!-- Official header -->

        <header class="report-header">

            <div class="report-bismillah">

                بسم الله الرحمن الرحیم

            </div>

            <h1>

                څلورمي امنیتي حوزه آمریت

            </h1>

            <h2>

                دفتر آمریت

            </h2>

            <h3>

                د وارده مکتوبونو راپور

            </h3>

        </header>


        <!-- Report information -->

        <div class="report-information">

            <span>

                د راپور نېټه:

                <?= incomingPrintEscape(
                    $reportDate
                ) ?>

            </span>


            <span>

                د مکتوبونو شمېر:

                <?= $totalLetters ?>

            </span>

        </div>


        <!-- Report type -->

        <div class="report-period">

            د راپور ډول:

            <?= incomingPrintEscape(
                $reportMode
            ) ?>


            <?php if (
                $mode === 'filtered' &&
                $search !== ''
            ): ?>

                |

                د لټون کلمه:

                <?= incomingPrintEscape(
                    $search
                ) ?>

            <?php endif; ?>

        </div>


        <!-- Official report table -->

        <table class="report-table"
               dir="rtl">


            <colgroup>

                <col style="width:5%">

                <col style="width:10%">

                <col style="width:29%">

                <col style="width:24%">

                <col style="width:13%">

                <col style="width:13%">

                <col style="width:6%">

            </colgroup>


            <thead>

                <tr>

                    <th>شمېره</th>

                    <th>صادره ګڼه</th>

                    <th>موضوع</th>

                    <th>رالېږونکې اداره</th>

                    <th>د مکتوب نېټه</th>

                    <th>د ترلاسه کولو نېټه</th>

                    <th>پاڼې</th>

                </tr>

            </thead>


            <tbody>

                <?php if (empty($letters)): ?>

                    <tr>

                        <td colspan="7">

                            مکتوبونه پیدا نه شول.

                        </td>

                    </tr>

                <?php else: ?>

                    <?php $number = 1; ?>


                    <?php foreach (
                        $letters as $letter
                    ): ?>

                        <tr>

                            <td>

                                <?= $number++ ?>

                            </td>


                            <td>

                                <?= incomingPrintValue(
                                    $letter['original_outgoing_no']
                                ) ?>

                            </td>


                            <td class="report-subject">

                                <?= incomingPrintValue(
                                    $letter['subject']
                                ) ?>

                            </td>


                            <td class="report-organization">

                                <?= incomingPrintValue(
                                    $letter['organization_name']
                                ) ?>

                            </td>


                            <td class="report-date">

                                <?= incomingPrintValue(
                                    $letter['letter_date']
                                ) ?>

                            </td>


                            <td class="report-date">

                                <?= incomingPrintValue(
                                    $letter['received_date']
                                ) ?>

                            </td>


                            <td>

                                <?= (int) $letter['page_count'] ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

            </tbody>

        </table>


        <!-- Report totals -->

        <div class="report-totals">

            <div>

                د ټولو مکتوبونو شمېر:

                <strong>

                    <?= $totalLetters ?>

                </strong>

            </div>


            <div>

                د ټولو پاڼو شمېر:

                <strong>

                    <?= $totalPages ?>

                </strong>

            </div>

        </div>


        <!-- Signature -->

        <div class="report-signature">

            د مسؤل لاسلیک:

            ______________________

        </div>


        <!-- Footer -->

        <footer class="report-footer">

            DDCMS —

            د اسنادو او مکاتبو ډیجیټل سیسټم

        </footer>

    </main>


    <script
        src="<?= BASE_URL ?>/assets/js/html2pdf.bundle.min.js">
    </script>


   <script>

const printReportBtn =
    document.getElementById("printReportBtn");

const savePdfBtn =
    document.getElementById("savePdfBtn");


// ========================================
// NORMAL PRINTING
// ========================================

if (printReportBtn) {

    printReportBtn.addEventListener(

        "click",

        function () {

            window.print();

        }

    );
}


// ========================================
// DIRECT PDF DOWNLOAD
// ========================================

if (savePdfBtn) {

    savePdfBtn.addEventListener(

        "click",

        async function () {

            const report =
                document.getElementById("printReport");


            if (
                !report ||
                typeof html2pdf === "undefined"
            ) {

                alert(
                    "د PDF جوړولو فایل پیدا نه شو."
                );

                return;
            }


            const originalText =
                savePdfBtn.textContent;


            savePdfBtn.disabled = true;

            savePdfBtn.textContent =
                "PDF جوړېږي...";


            const reportDate =
                <?= json_encode($reportDate) ?>;


            const options = {

                margin: 12,

                filename:
                    "Incoming_Report_"
                    + reportDate
                    + ".pdf",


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

                    avoid: [

                        "tr",

                        ".report-signature"

                    ]

                }

            };


            report.classList.add(
                "pdf-export-mode"
            );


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

                alert(
                    "د PDF جوړولو پر مهال ستونزه رامنځته شوه."
                );


            } finally {

                report.classList.remove(
                    "pdf-export-mode"
                );

                savePdfBtn.disabled = false;

                savePdfBtn.textContent =
                    originalText;

            }

        }

    );
}

</script>

</body>

</html>