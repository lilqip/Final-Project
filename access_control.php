<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function ensureSessionStarted(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

function normalizeRole(?string $role): string
{
    $clean = strtolower(trim((string) $role));
    if ($clean === 'manager' || $clean === 'court_owner' || $clean === 'venue_owner') {
        return 'venue_owner';
    }
    if ($clean === 'player') {
        return 'player';
    }
    return $clean;
}

function getAccountRoleColumn($conn): string
{
    $row = dbFetchOne(
        $conn,
        "SELECT CASE WHEN COL_LENGTH('Account_Details', 'roles') IS NOT NULL THEN 'roles' ELSE 'role' END AS col_name"
    );
    return $row['col_name'] ?? 'roles';
}

function currentUser($conn = null): ?array
{
    ensureSessionStarted();
    if (!isset($_SESSION['acc_id'])) {
        return null;
    }

    $accId = (int) $_SESSION['acc_id'];
    if ($conn === null) {
        return [
            'acc_id' => $accId,
            'username' => (string) ($_SESSION['username'] ?? ''),
            'role' => normalizeRole((string) ($_SESSION['role'] ?? '')),
            'full_name' => (string) ($_SESSION['full_name'] ?? ''),
            'avatar_path' => (string) ($_SESSION['avatar_path'] ?? ''),
        ];
    }

    $roleCol = getAccountRoleColumn($conn);
    $avatarExpr = "CASE WHEN COL_LENGTH('Account_Details', 'avatar_path') IS NOT NULL THEN avatar_path ELSE NULL END AS avatar_path";
    $user = dbFetchOne(
        $conn,
        "SELECT acc_id, full_name, username, email, phone, address, {$roleCol} AS raw_role, {$avatarExpr}
         FROM Account_Details WHERE acc_id = ?",
        [$accId]
    );
    if (!$user) {
        return null;
    }

    $user['role'] = normalizeRole((string) ($user['raw_role'] ?? ''));
    $_SESSION['role'] = $user['role'];
    $_SESSION['full_name'] = (string) ($user['full_name'] ?? '');
    $_SESSION['avatar_path'] = (string) ($user['avatar_path'] ?? '');
    return $user;
}

function requireAuthPage($conn = null): array
{
    $user = currentUser($conn);
    if ($user === null) {
        header('Location: login.html?error=auth_required');
        exit;
    }
    return $user;
}

function requireRolePage(array $allowedRoles, $conn = null): array
{
    $user = requireAuthPage($conn);
    $normalizedAllowed = array_map('normalizeRole', $allowedRoles);
    if (!in_array($user['role'], $normalizedAllowed, true)) {
        http_response_code(403);
        $fallback = $user['role'] === 'venue_owner' ? 'court_owner_main_page.php' : 'user_main_page.php';
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Access Denied</title>'
            . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>'
            . '<body class="bg-light d-flex align-items-center justify-content-center min-vh-100">'
            . '<div class="card shadow-sm p-4 text-center" style="max-width:440px">'
            . '<h1 class="h4 mb-2">403 — Access Denied</h1>'
            . '<p class="text-muted mb-3">Your account role does not have permission to view this page.</p>'
            . '<a href="' . htmlspecialchars($fallback, ENT_QUOTES, 'UTF-8') . '" class="btn btn-primary">Go to My Dashboard</a>'
            . '</div></body></html>';
        exit;
    }
    return $user;
}

function requireAuthApi($conn = null): array
{
    $user = currentUser($conn);
    if ($user === null) {
        jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401);
    }
    return $user;
}

function requireRoleApi(array $allowedRoles, $conn = null): array
{
    $user = requireAuthApi($conn);
    $normalizedAllowed = array_map('normalizeRole', $allowedRoles);
    if (!in_array($user['role'], $normalizedAllowed, true)) {
        jsonResponse(['ok' => false, 'error' => 'Forbidden for your account role.'], 403);
    }
    return $user;
}
