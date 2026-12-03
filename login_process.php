<?php
declare(strict_types=1);

require_once __DIR__ . '/access_control.php';

function redirectWithLoginError(string $error, string $username = ''): void
{
    $params = ['error' => $error];
    if ($username !== '') {
        $params['username'] = $username;
    }
    header('Location: login.html?' . http_build_query($params));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectWithLoginError('invalid_request');
}

$username = trim((string) ($_POST['username'] ?? ''));
$password = (string) ($_POST['password'] ?? '');

if ($username === '' || $password === '') {
    redirectWithLoginError('invalid_credentials', $username);
}

$conn = getDbConnection();
if (!$conn) {
    redirectWithLoginError('service_unavailable', $username);
}

try {
    $roleCol = getAccountRoleColumn($conn);
    $avatarExpr = "CASE WHEN COL_LENGTH('Account_Details', 'avatar_path') IS NOT NULL THEN avatar_path ELSE NULL END AS avatar_path";
    $user = dbFetchOne(
        $conn,
        "SELECT acc_id, full_name, username, user_password, {$roleCol} AS raw_role, {$avatarExpr} FROM Account_Details WHERE username = ?",
        [$username]
    );
    if (!$user) {
        sqlsrv_close($conn);
        redirectWithLoginError('invalid_credentials', $username);
    }

    $stored = (string) ($user['user_password'] ?? '');
    $valid = password_verify($password, $stored) || ($stored !== '' && hash_equals($stored, $password));
    if (!$valid) {
        sqlsrv_close($conn);
        redirectWithLoginError('invalid_credentials', $username);
    }

    $role = normalizeRole((string) ($user['raw_role'] ?? ''));
    if ($role === '') {
        sqlsrv_close($conn);
        redirectWithLoginError('role_not_configured', $username);
    }

    ensureSessionStarted();
    session_regenerate_id(true);
    $_SESSION['acc_id'] = (int) $user['acc_id'];
    $_SESSION['username'] = (string) $user['username'];
    $_SESSION['full_name'] = (string) ($user['full_name'] ?? '');
    $_SESSION['role'] = $role;
    $_SESSION['avatar_path'] = (string) ($user['avatar_path'] ?? '');

    sqlsrv_close($conn);

    if ($role === 'venue_owner') {
        header('Location: court_owner_main_page.php');
        exit;
    }
    if ($role === 'player') {
        header('Location: user_main_page.php');
        exit;
    }

    redirectWithLoginError('unsupported_role', $username);
} catch (Throwable $e) {
    error_log('Login error: ' . $e->getMessage());
    sqlsrv_close($conn);
    redirectWithLoginError('service_unavailable', $username);
}
