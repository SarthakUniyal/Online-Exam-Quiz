<?php
// includes/auth.php - starts the session and protects pages by role

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Use at the top of a page: requireRole('student');  or  requireRole('admin');
function requireRole($role)
{
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== $role) {
        header("Location: ../login.php");   // pages in admin/ and student/ are one level deep
        exit;
    }
}   