<?php

require_once "../config/database.php";
require_once "../includes/auth.php";

requireLogin();

$page_title = "ډشبورډ";

// Count documents from each table
$document_tables = [
    "outgoing_letters" => [
        "label" => "صادره مکتوبونه",
        "icon" => "fa-paper-plane"
    ],

    "incoming_letters" => [
        "label" => "وارده مکتوبونه",
        "icon" => "fa-inbox"
    ],

    "decision_letters" => [
        "label" => "فیصله خطونه",
        "icon" => "fa-scale-balanced"
    ],

    "petitions" => [
        "label" => "عریضې",
        "icon" => "fa-file-pen"
    ],

    "inquiries" => [
        "label" => "استعلامونه",
        "icon" => "fa-clipboard-question"
    ],

    "miscellaneous_documents" => [
        "label" => "متفرقه اسناد",
        "icon" => "fa-folder-tree"
    ]
];

$statistics = [];
$total_documents = 0;

foreach ($document_tables as $table => $item) {

    $sql = "SELECT COUNT(*) FROM `$table`
            WHERE deleted_at IS NULL";

    $count = (int) $pdo->query($sql)->fetchColumn();

    $statistics[] = [
        "label" => $item["label"],
        "icon" => $item["icon"],
        "count" => $count
    ];

    $total_documents += $count;
}

require_once "../includes/header.php";

?>

<div class="welcome-section">
    <div>
        <h2><i class="fa-solid fa-landmark"></i>   ښه راغلاست، <?= htmlspecialchars($_SESSION['admin_name']) ?>!</h2>
        <p>د خپلې ادارې اسناد په یوه منظم ځای کې مدیریت کړئ.</p>
        
    </div>

    <div class="welcome-icon"><img src="<?=BASE_URL ?>/assets/images/welcome-icon.jpg" alt="welcome"></div>
</div>

<div class="section-heading">
  <h3>
    <i class="fa-solid fa-chart-column"></i>
    د سیستم عمومي احصائیه
</h3>
    <span>د اسنادو ټولیز شمېر</span>
</div>

<div class="stats-grid">

    <div class="stat-card total-card">
        <div class="stat-icon"><i class="fa-solid fa-folder-open"></i></div>
        <div>
            <p>ټول اسناد</p>
            <h2><?= number_format($total_documents) ?></h2>
        </div>
    </div>

    <?php foreach ($statistics as $item): ?>

        <div class="stat-card">
            <div class="stat-icon">
    <i class="fa-solid <?= htmlspecialchars($item['icon']) ?>"></i>
</div>

            <div>
                <p><?= htmlspecialchars($item['label']) ?></p>
                <h2><?= number_format($item['count']) ?></h2>
            </div>
        </div>

    <?php endforeach; ?>

</div>

<div class="section-heading">
   <h3>
    <i class="fa-solid fa-bolt"></i>
    چټک لاسرسی
</h3>
    <span>د اسنادو د ثبت برخې</span>
</div>

<div class="quick-grid">

    <a href="#" class="quick-card">
        <span>
    <i class="fa-solid fa-paper-plane"></i>
</span>
        <strong>نوی صادره مکتوب</strong>
        <small>د صادره مکتوب ثبت</small>
    </a>

    <a href="#" class="quick-card">
      <span>
    <i class="fa-solid fa-file-import"></i>
</span>
        <strong>نوی وارده مکتوب</strong>
        <small>د وارده مکتوب ثبت</small>
    </a>

    <a href="#" class="quick-card">
       <span>
    <i class="fa-solid fa-file-pen"></i>
</span>
        <strong>نوې عریضه</strong>
        <small>د عریضې ثبت</small>
    </a>

    <a href="#" class="quick-card">
       <span>
    <i class="fa-solid fa-scale-balanced"></i>
</span>
        <strong>نوې فیصله خط</strong>
        <small>د فیصله خط ثبت</small>
    </a>

</div>

<?php require_once "../includes/footer.php"; ?>