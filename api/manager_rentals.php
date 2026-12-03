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
        "SELECT b.booking_id, b.court_id, b.[date],
                CONVERT(VARCHAR(5), b.start_time, 108) AS start_time,
                CONVERT(VARCHAR(5), b.end_time, 108) AS end_time,
                b.status, b.total_price, b.receipt_code, b.notes,
                c.name AS court_name, v.name AS venue_name,
                a.full_name AS player_name, a.username AS player_username
         FROM dbo.bookings b
         INNER JOIN dbo.court c ON c.court_id = b.court_id
         INNER JOIN dbo.Venues v ON v.venue_id = c.venue_id
         LEFT JOIN dbo.Account_Details a ON a.acc_id = b.user_id
         WHERE v.acc_id = ?
         ORDER BY b.[date] DESC, b.start_time DESC",
        [$accId]
    );
    sqlsrv_close($conn);
    jsonResponse(['ok' => true, 'rentals' => $rows]);
}

$body = readJsonBody();

if ($method === 'POST') {
    $courtId = (int) ($body['court_id'] ?? 0);
    $date = trim((string) ($body['date'] ?? ''));
    $startTime = trim((string) ($body['start_time'] ?? ''));
    $endTime = trim((string) ($body['end_time'] ?? ''));
    $notes = trim((string) ($body['notes'] ?? 'Walk-in / Manager Rental'));

    if ($courtId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $startTime === '' || $endTime === '') {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'court_id, date, start_time, and end_time are required.'], 400);
    }

    try {
        $hours = (parseMinutes($endTime) - parseMinutes($startTime)) / 60.0;
        if ($hours <= 0) {
            sqlsrv_close($conn);
            jsonResponse(['ok' => false, 'error' => 'End time must be after start time.'], 400);
        }
    } catch (InvalidArgumentException $e) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
    }

    $court = dbFetchOne(
        $conn,
        "SELECT c.court_id, c.hourly_rate FROM dbo.court c INNER JOIN dbo.Venues v ON v.venue_id = c.venue_id WHERE c.court_id = ? AND v.acc_id = ?",
        [$courtId, $accId]
    );
    if (!$court) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Court not found or not owned by you.'], 403);
    }

    if (!sqlsrv_begin_transaction($conn)) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Transaction error.'], 500);
    }

    try {
        $existing = dbFetchAll(
            $conn,
            "SELECT CONVERT(VARCHAR(5), start_time, 108) AS start_time, CONVERT(VARCHAR(5), end_time, 108) AS end_time, status
             FROM dbo.bookings WITH (UPDLOCK, HOLDLOCK)
             WHERE court_id = ? AND [date] = ? AND ISNULL(status, N'Confirmed') <> N'Cancelled'",
            [$courtId, $date]
        );
        $blocked = dbFetchAll(
            $conn,
            "SELECT CONVERT(VARCHAR(5), start_time, 108) AS start_time, CONVERT(VARCHAR(5), end_time, 108) AS end_time, reason
             FROM dbo.blocked_slots WITH (UPDLOCK, HOLDLOCK)
             WHERE court_id = ? AND [date] = ?",
            [$courtId, $date]
        );
        $conflict = checkCourtSlotConflict($startTime, $endTime, $existing, $blocked);
        if ($conflict['conflict']) {
            sqlsrv_rollback($conn);
            sqlsrv_close($conn);
            jsonResponse(['ok' => false, 'error' => $conflict['reason']], 409);
        }

        $totalPrice = isset($body['total_price']) && $body['total_price'] !== ''
            ? (float) $body['total_price']
            : round((float) $court['hourly_rate'] * $hours, 2);
        $receiptCode = generateReceiptCode('MR');

        dbExecute(
            $conn,
            "INSERT INTO dbo.bookings (user_id, court_id, [date], start_time, end_time, status, total_price, receipt_code, notes)
             VALUES (?, ?, ?, ?, ?, N'Confirmed', ?, ?, ?)",
            [$accId, $courtId, $date, $startTime, $endTime, $totalPrice, $receiptCode, $notes]
        );
        sqlsrv_commit($conn);
        sqlsrv_close($conn);
        jsonResponse(['ok' => true, 'receipt_code' => $receiptCode, 'message' => 'Court rental created.'], 201);
    } catch (Throwable $e) {
        sqlsrv_rollback($conn);
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Failed to create court rental.'], 500);
    }
}

if ($method === 'PATCH') {
    $bookingId = (int) ($body['booking_id'] ?? 0);
    $status = trim((string) ($body['status'] ?? ''));
    if ($bookingId <= 0 || !in_array($status, ['Confirmed', 'Completed', 'Cancelled'], true)) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Valid booking_id and status (Confirmed, Completed, Cancelled) required.'], 400);
    }

    $affected = dbExecute(
        $conn,
        "UPDATE b
         SET b.status = ?
         FROM dbo.bookings b
         INNER JOIN dbo.court c ON c.court_id = b.court_id
         INNER JOIN dbo.Venues v ON v.venue_id = c.venue_id
         WHERE b.booking_id = ? AND v.acc_id = ?",
        [$status, $bookingId, $accId]
    );
    sqlsrv_close($conn);
    if ($affected === 0) {
        jsonResponse(['ok' => false, 'error' => 'Rental not found.'], 404);
    }
    jsonResponse(['ok' => true, 'message' => 'Rental status updated.']);
}

sqlsrv_close($conn);
jsonResponse(['ok' => false, 'error' => 'Method not allowed.'], 405);
