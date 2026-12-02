<?php

require_once "config/database.php";

$full_name = "Ahmad Shah AMir";
$username = "@Amir";
$plain_password = "Admin@123456";

$hashed_password = password_hash(
    $plain_password,
    PASSWORD_DEFAULT
);

$sql = "INSERT INTO users
        (full_name, username, password, is_active)
        VALUES
        (:full_name, :username, :password, 1)";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    ":full_name" => $full_name,
    ":username" => $username,
    ":password" => $hashed_password
]);

echo "Admin account created successfully!";