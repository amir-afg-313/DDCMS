
<?php
require_once __DIR__ . '/../config/app.php';
$page_title = $page_title ?? "ډشبورډ";
?>

<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= htmlspecialchars($page_title) ?> | د اسنادو مدیریت</title>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/fontawesome/css/all.min.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/admin.css">
</head>

<body>

<div class="app-layout">

    <?php require_once __DIR__ . "/sidebar.php"; ?>

    <main class="main-content">

        <header class="topbar">

            <button class="menu-toggle" id="menuToggle">
                ☰
            </button>

            <div class="topbar-title">
                <h3><?= htmlspecialchars($page_title) ?></h3>
                <small>د دولتي اسنادو او مکاتیبو مدیریت سیستم</small>
            </div>

            <div class="admin-profile">
                <div class="admin-avatar"><img src="<?=BASE_URL ?>/assets/images/Admin.png" alt="Admin"></div>

                <div>
                    <strong>
                        <?= htmlspecialchars($_SESSION['admin_name']) ?>
                    </strong>
                    <small>سیستم مدیر</small>
                </div>
            </div>

        </header>

       <section class="page-content">