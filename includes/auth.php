<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if admin is logged in
function isLoggedIn(): bool
{
    return isset($_SESSION['admin_id']);
}

// Protect admin pages
function requireLogin(): void
{
    if (!isLoggedIn()) {
        header("Location: ../login.php");
        exit;
    }
}