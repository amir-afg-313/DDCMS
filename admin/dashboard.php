<?php

require_once "../config/database.php";
require_once "../includes/auth.php";

requireLogin();

$page_title = "ډشبورډ";

// Count documents from each table
$document_tables = [
    "outgoing_letters" => "صادره مکتوبونه",
    "incoming_letters" => "وارده مکتوبونه",
    "decision_letters" => "فیصله خطونه",
    "petitions" => "عریضې",
    "inquiries" => "استعلامونه",
    "miscellaneous_documents" => "متفرقه اسناد"
];

$statistics = [];
$total_documents = 0;

foreach ($document_tables as $table => $label) {

    $sql = "SELECT COUNT(*) FROM `$table`
            WHERE deleted_at IS NULL";

    $count = (int) $pdo->query($sql)->fetchColumn();

    $statistics[] = [
        "label" => $label,
        "count" => $count
    ];

    $total_documents += $count;
}

require_once "../includes/header.php";

?>

<div class="welcome-section">
    <div>
        <h2>ښه راغلاست، <?= htmlspecialchars($_SESSION['admin_name']) ?>!</h2>
        <p>د خپلې ادارې اسناد په یوه منظم ځای کې مدیریت کړئ.</p>
    </div>

    <div class="welcome-icon"><img src="<?=BASE_URL ?>/assets/images/welcome-icon.jpg" alt="welcome"></div>
</div>

<div class="section-heading">
    <h3>د سیستم عمومي احصائیه</h3>
    <span>د اسنادو ټولیز شمېر</span>
</div>

<div class="stats-grid">

    <div class="stat-card total-card">
        <div class="stat-icon">📁</div>
        <div>
            <p>ټول اسناد</p>
            <h2><?= number_format($total_documents) ?></h2>
        </div>
    </div>

    <?php foreach ($statistics as $item): ?>

        <div class="stat-card">
            <div class="stat-icon">📄</div>

            <div>
                <p><?= htmlspecialchars($item['label']) ?></p>
                <h2><?= number_format($item['count']) ?></h2>
            </div>
        </div>

    <?php endforeach; ?>

</div>

<div class="section-heading">
    <h3>چټک لاسرسی</h3>
    <span>د اسنادو د ثبت برخې</span>
</div>

<div class="quick-grid">

    <a href="#" class="quick-card">
        <span>📤</span>
        <strong>نوی صادره مکتوب</strong>
        <small>د صادره مکتوب ثبت</small>
    </a>

    <a href="#" class="quick-card">
        <span>📥</span>
        <strong>نوی وارده مکتوب</strong>
        <small>د وارده مکتوب ثبت</small>
    </a>

    <a href="#" class="quick-card">
        <span>📝</span>
        <strong>نوې عریضه</strong>
        <small>د عریضې ثبت</small>
    </a>

    <a href="#" class="quick-card">
        <span>📜</span>
        <strong>نوې فیصله خط</strong>
        <small>د فیصله خط ثبت</small>
    </a>

</div>

<?php require_once "../includes/footer.php"; ?>