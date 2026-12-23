<aside class="sidebar" id="sidebar">

    <div class="brand">
        <div class="brand-icon"><img src="<?=BASE_URL ?>/assets/images/logo.png" alt="Logo"></div>
        <div>
            <h2>د اسنادو مدیریت</h2>
            <small>اداري سیستم</small>
        </div>
    </div>

    <nav class="sidebar-nav">

        <span class="nav-title">اصلي برخه<i class="fa-solid fa-gauge-high"></i></span>

       <a href="<?= BASE_URL ?>/admin/dashboard.php"
   class="nav-link">
<i class="fa-solid fa-table-columns"></i>
    <span>ډشبورډ</span>
</a>
 
<a class="nav-link" href="<?= BASE_URL ?>/admin/outgoing/index.php">

    <i class="fa-solid fa-paper-plane"></i>

    <span class="nav-title">صادره  مکتوبونه</span>

</a>

<a class="nav-link" href="<?= BASE_URL ?>/admin/incoming/index.php">

    <i class="fa-solid fa-inbox"></i>

    <span class="nav-title">وارده مکتوبونه</span>

</a>

        <a href="<?= BASE_URL ?>/admin/decisions/index.php"
   class="nav-link <?= strpos($_SERVER['SCRIPT_NAME'], '/admin/decisions/') !== false ? 'active' : '' ?>">

    <i class="fa-solid fa-scale-balanced"></i>

    <span>فیصلې</span>

</a>

        <a href="#" class="nav-link">
           <i class="fa-solid fa-file-pen"></i>
            <span>عریضې</span>
        </a>

        <a href="#" class="nav-link">
       <i class="fa-solid fa-clipboard-question"></i>
            <span>استعلامونه</span>
        </a>

        <a href="#" class="nav-link">
          <i class="fa-solid fa-folder-tree"></i>
            <span>متفرقه اسناد</span>
        </a>

        <a href="#" class="nav-link">
           <i class="fa-solid fa-file-lines"></i>
            <span>د اسنادو فورمټونه</span>
        </a>

        <span class="nav-title">نورې برخې</span>

        <a href="#" class="nav-link">
           <i class="fa-solid fa-chart-column"></i>
            <span>راپورونه</span>
        </a>

        <a href="#" class="nav-link">
          <i class="fa-solid fa-box-archive"></i>
            <span>آرشیف</span>
        </a>

        <a href="#" class="nav-link">
           <i class="fa-solid fa-gear"></i>
            <span>تنظیمات</span>
        </a>

    </nav>

    <div class="sidebar-bottom">
        <a href="<?= BASE_URL ?>/logout.php" class="nav-link logout-link">
            <i class="fa-solid fa-right-from-bracket"></i>
            <span>له سیستم څخه وتل</span>
        </a>
    </div>

</aside>