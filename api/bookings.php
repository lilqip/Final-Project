<?php
declare(strict_types=1);

require_once __DIR__ . '/../access_control.php';
require_once __DIR__ . '/../booking_logic.php';

$conn = getDbConnection();
if (!$conn) {
    jsonResponse(['ok' => false, 'error' => 'Database unavailable.'], 503);
}

$user = requireAuthApi($conn);
$accId = (int) $user['acc_id'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    try {
        $rows = dbFetchAll(
            $conn,
            "SELECT b.booking_id, b.court_id, b.[date],
                    CONVERT(VARCHAR(5), b.start_time, 108) AS start_time,
                    CONVERT(VARCHAR(5), b.end_time, 108) AS end_time,
                    b.status, b.total_price, b.receipt_code, b.notes, b.created_at,
                    c.name AS court_name, c.hourly_rate,
                    v.name AS venue_name, v.location AS venue_location
             FROM dbo.bookings b
             INNER JOIN dbo.court c ON c.court_id = b.court_id
             INNER JOIN dbo.Venues v ON v.venue_id = c.venue_id
             WHERE b.user_id = ?
               -- Walk-in rentals are stored under the venue owner's own user_id; they are not personal bookings.
               AND (v.acc_id IS NULL OR v.acc_id <> b.user_id)
             ORDER BY b.[date] DESC, b.start_time DESC",
            [$accId]
        );
        sqlsrv_close($conn);
        jsonResponse(['ok' => true, 'bookings' => $rows]);
    } catch (Throwable $e) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Failed to fetch bookings.'], 500);
    }
}

if ($method === 'POST') {
    $body = readJsonBody();
    $action = trim((string) ($body['action'] ?? 'create'));

    if ($action === 'cancel') {
        $bookingId = (int) ($body['booking_id'] ?? 0);
        if ($bookingId <= 0) {
            sqlsrv_close($conn);
            jsonResponse(['ok' => false, 'error' => 'Invalid booking_id.'], 400);
        }
        $affected = dbExecute(
            $conn,
            "UPDATE dbo.bookings SET status = N'Cancelled'
             WHERE booking_id = ? AND user_id = ? AND status <> N'Completed'
               AND NOT EXISTS (
                   SELECT 1 FROM dbo.court c
                   INNER JOIN dbo.Venues v ON v.venue_id = c.venue_id
                   WHERE c.court_id = dbo.bookings.court_id AND v.acc_id = dbo.bookings.user_id
               )",
            [$bookingId, $accId]
        );
        sqlsrv_close($conn);
        if ($affected === 0) {
            jsonResponse(['ok' => false, 'error' => 'Booking not found or cannot be cancelled.'], 404);
        }
        jsonResponse(['ok' => true, 'message' => 'Booking cancelled.']);
    }

    $courtId = (int) ($body['court_id'] ?? 0);
    $date = trim((string) ($body['date'] ?? ''));
    $startTime = trim((string) ($body['start_time'] ?? ''));
    $endTime = trim((string) ($body['end_time'] ?? ''));
    $notes = trim((string) ($body['notes'] ?? ''));

    if ($courtId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $startTime === '' || $endTime === '') {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'court_id, date, start_time, and end_time are required.'], 400);
    }

    try {
        $durationHours = (parseMinutes($endTime) - parseMinutes($startTime)) / 60.0;
        if ($durationHours <= 0) {
            sqlsrv_close($conn);
            jsonResponse(['ok' => false, 'error' => 'End time must be after start time.'], 400);
        }
    } catch (InvalidArgumentException $e) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
    }

    if (!sqlsrv_begin_transaction($conn)) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Could not start transaction.'], 500);
    }

    try {
        $court = dbFetchOne(
            $conn,
            "SELECT c.court_id, c.hourly_rate, v.acc_id AS venue_owner_id
             FROM dbo.court c
             LEFT JOIN dbo.Venues v ON v.venue_id = c.venue_id
             WHERE c.court_id = ? AND ISNULL(c.is_active, 1) = 1",
            [$courtId]
        );
        if (!$court) {
            sqlsrv_rollback($conn);
            sqlsrv_close($conn);
            jsonResponse(['ok' => false, 'error' => 'Court not found or inactive.'], 404);
        }
        if ((int) ($court['venue_owner_id'] ?? 0) === $accId) {
            sqlsrv_rollback($conn);
            sqlsrv_close($conn);
            jsonResponse(['ok' => false, 'error' => 'You cannot book a court at your own venue.'], 403);
        }

        // Lock matching court/date rows during conflict check to prevent race conditions
        $existingBookings = dbFetchAll(
            $conn,
            "SELECT CONVERT(VARCHAR(5), start_time, 108) AS start_time,
                    CONVERT(VARCHAR(5), end_time, 108) AS end_time,
                    status
             FROM dbo.bookings WITH (UPDLOCK, HOLDLOCK)
             WHERE court_id = ? AND [date] = ? AND ISNULL(status, N'Confirmed') <> N'Cancelled'",
            [$courtId, $date]
        );

        $blocked = dbFetchAll(
            $conn,
            "SELECT CONVERT(VARCHAR(5), start_time, 108) AS start_time,
                    CONVERT(VARCHAR(5), end_time, 108) AS end_time,
                    reason
             FROM dbo.blocked_slots WITH (UPDLOCK, HOLDLOCK)
             WHERE court_id = ? AND [date] = ?",
            [$courtId, $date]
        );

        $conflict = checkCourtSlotConflict($startTime, $endTime, $existingBookings, $blocked);
        if ($conflict['conflict']) {
            sqlsrv_rollback($conn);
            sqlsrv_close($conn);
            jsonResponse(['ok' => false, 'error' => $conflict['reason']], 409);
        }

        $totalPrice = round((float) $court['hourly_rate'] * $durationHours, 2);
        $receiptCode = generateReceiptCode('PB');

        dbExecute(
            $conn,
            "INSERT INTO dbo.bookings (user_id, court_id, [date], start_time, end_time, status, total_price, receipt_code, notes)
             VALUES (?, ?, ?, ?, ?, N'Confirmed', ?, ?, ?)",
            [$accId, $courtId, $date, $startTime, $endTime, $totalPrice, $receiptCode, $notes]
        );

        sqlsrv_commit($conn);
        sqlsrv_close($conn);
        jsonResponse([
            'ok' => true,
            'receipt_code' => $receiptCode,
            'total_price' => $totalPrice,
            'message' => 'Court booked successfully.',
        ], 201);
    } catch (Throwable $e) {
        sqlsrv_rollback($conn);
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Booking failed: ' . $e->getMessage()], 500);
    }
}

sqlsrv_close($conn);
jsonResponse(['ok' => false, 'error' => 'Method not allowed.'], 405);
