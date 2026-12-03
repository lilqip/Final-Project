<?php
session_start();

if (!isset($_SESSION['acc_id'])) {
    header('Location: ../login.html');
    exit();
}

$role = strtolower(trim((string) ($_SESSION['role'] ?? '')));

if ($role === 'player') {
    header('Location: ../user_main_page.html');
    exit();
}

if ($role === 'venue_owner') {
    header('Location: ../court_owner_main_page.php');
    exit();
}

$error = $role === '' ? 'role_not_configured' : 'unsupported_role';
header('Location: ../login.html?error=' . $error);
exit();
