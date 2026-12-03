<?php
declare(strict_types=1);

require_once __DIR__ . '/../access_control.php';
require_once __DIR__ . '/../booking_logic.php';

$conn = getDbConnection();
if (!$conn) {
    jsonResponse(['ok' => false, 'error' => 'Database unavailable.'], 503);
}

$user = requireRoleApi(['venue_owner'], $conn);
$accId = (int) $user['acc_id'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $rows = dbFetchAll(
        $conn,
        "SELECT bs.block_id, bs.court_id, bs.[date],
                CONVERT(VARCHAR(5), bs.start_time, 108) AS start_time,
                CONVERT(VARCHAR(5), bs.end_time, 108) AS end_time,
                bs.reason,
                c.name AS court_name, v.name AS venue_name
         FROM dbo.blocked_slots bs
         INNER JOIN dbo.court c ON c.court_id = bs.court_id
         INNER JOIN dbo.Venues v ON v.venue_id = c.venue_id
         WHERE v.acc_id = ?
         ORDER BY bs.[date] ASC, bs.start_time ASC",
        [$accId]
    );
    sqlsrv_close($conn);
    jsonResponse(['ok' => true, 'blocked_slots' => $rows]);
}

$body = readJsonBody();

if ($method === 'POST') {
    $courtId = (int) ($body['court_id'] ?? 0);
    $date = trim((string) ($body['date'] ?? ''));
    $startTime = trim((string) ($body['start_time'] ?? ''));
    $endTime = trim((string) ($body['end_time'] ?? ''));
    $reason = trim((string) ($body['reason'] ?? 'Maintenance'));

    if ($courtId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $startTime === '' || $endTime === '') {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'court_id, date, start_time, and end_time are required.'], 400);
    }

    try {
        if (parseMinutes($endTime) <= parseMinutes($startTime)) {
            sqlsrv_close($conn);
            jsonResponse(['ok' => false, 'error' => 'End time must be after start time.'], 400);
        }
    } catch (InvalidArgumentException $e) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
    }

    $owns = dbFetchOne(
        $conn,
        "SELECT c.court_id FROM dbo.court c INNER JOIN dbo.Venues v ON v.venue_id = c.venue_id WHERE c.court_id = ? AND v.acc_id = ?",
        [$courtId, $accId]
    );
    if (!$owns) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Court not found or not owned by you.'], 403);
    }

    dbExecute(
        $conn,
        "INSERT INTO dbo.blocked_slots (court_id, acc_id, [date], start_time, end_time, reason)
         VALUES (?, ?, ?, ?, ?, ?)",
        [$courtId, $accId, $date, $startTime, $endTime, $reason]
    );
    sqlsrv_close($conn);
    jsonResponse(['ok' => true, 'message' => 'Hours blocked successfully.'], 201);
}

if ($method === 'DELETE') {
    $blockId = (int) ($body['block_id'] ?? ($_GET['block_id'] ?? 0));
    if ($blockId <= 0) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'block_id is required.'], 400);
    }

    $affected = dbExecute(
        $conn,
        "DELETE bs
         FROM dbo.blocked_slots bs
         INNER JOIN dbo.court c ON c.court_id = bs.court_id
         INNER JOIN dbo.Venues v ON v.venue_id = c.venue_id
         WHERE bs.block_id = ? AND v.acc_id = ?",
        [$blockId, $accId]
    );
    sqlsrv_close($conn);
    if ($affected === 0) {
        jsonResponse(['ok' => false, 'error' => 'Blocked slot not found.'], 404);
    }
    jsonResponse(['ok' => true, 'message' => 'Blocked hours removed.']);
}

sqlsrv_close($conn);
jsonResponse(['ok' => false, 'error' => 'Method not allowed.'], 405);
