<?php

require_once "config/database.php";
require_once "includes/auth.php";

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {

        $error = "مهرباني وکړئ ټول معلومات داخل کړئ.";

    } else {

        $sql = "SELECT id, full_name, username, password, is_active
                FROM users
                WHERE username = :username
                LIMIT 1";

        $stmt = $pdo->prepare($sql);
        $stmt->execute(['username' => $username]);

        $admin = $stmt->fetch();

        if (
            $admin &&
            (int)$admin['is_active'] === 1 &&
            password_verify($password, $admin['password'])
        ) {

            session_regenerate_id(true);

            $_SESSION['admin_id'] = $admin['id'];
            $_SESSION['admin_name'] = $admin['full_name'];

            header("Location: admin/dashboard.php");
            exit;

        } else {

            $error = "Username یا Password ناسم دی، یا حساب غیرفعال دی.";

        }
    }
}
?>

<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>د مدیر ننوتل</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/fontawesome/css/all.min.css">
</head>
<body>

    <h2>د سیستم مدیر ته ښه راغلاست</h2>

    <?php if ($error): ?>
        <p style="color:red;">
            <?= htmlspecialchars($error) ?>
        </p>
    <?php endif; ?>

    <form method="POST">

        <label>د کارن نوم</label>
        <input type="text" name="username" required>

        <br><br>

        <label>پټ نوم</label>
        <input type="password" name="password" required>

        <br><br>

        <button type="submit">سیستم ته ننوتل</button>

    </form>

</body>
</html>