<?php
// Shared session check. Include this file, then call require_login() before any output.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// $role: 'employee', 'customer', or null for any logged-in user
function require_login(?string $role = null): void {
    // Not logged in
    if (empty($_SESSION['username']) || empty($_SESSION['role'])) {
        header('Location: ./login.php');
        exit;
    }

    // A forced password change comes before everything else
    if (!empty($_SESSION['must_change_password'])
        && basename($_SERVER['SCRIPT_NAME']) !== 'change-password.php') {
        header('Location: ./change-password.php');
        exit;
    }

    // Wrong role: send them back to their own main page
    if ($role !== null && $_SESSION['role'] !== $role) {
        $home = $_SESSION['role'] === 'employee' ? './emp_main.php' : './cust_main.php';
        header('Location: ' . $home);
        exit;
    }
}?>
