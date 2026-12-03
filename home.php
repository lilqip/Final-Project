<?php
declare(strict_types=1);

require_once __DIR__ . '/access_control.php';

ensureSessionStarted();
if (!isset($_SESSION['acc_id'])) {
    header('Location: login.html');
    exit;
}

$role = normalizeRole((string) ($_SESSION['role'] ?? ''));
if ($role === 'player') {
    header('Location: user_main_page.php');
    exit;
}
if ($role === 'venue_owner') {
    header('Location: court_owner_main_page.php');
    exit;
}

header('Location: login.html?error=role_not_configured');
exit;
