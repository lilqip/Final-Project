<?php
declare(strict_types=1);

require_once __DIR__ . '/../access_control.php';
require_once __DIR__ . '/../booking_logic.php';

$conn = getDbConnection();
if (!$conn) {
    jsonResponse(['ok' => false, 'error' => 'Database unavailable.'], 503);
}

requireAuthApi($conn);

$courtId = (int) ($_GET['court_id'] ?? 0);
$date = trim((string) ($_GET['date'] ?? ''));

if ($courtId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    sqlsrv_close($conn);
    jsonResponse(['ok' => false, 'error' => 'Valid court_id and date (YYYY-MM-DD) are required.'], 400);
}

try {
    $court = dbFetchOne(
        $conn,
        "SELECT c.court_id, c.name AS court_name, c.hourly_rate, v.name AS venue_name, v.location
         FROM dbo.court c
         INNER JOIN dbo.Venues v ON v.venue_id = c.venue_id
         WHERE c.court_id = ?",
        [$courtId]
    );
    if (!$court) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Court not found.'], 404);
    }

    $bookings = dbFetchAll(
        $conn,
        "SELECT CONVERT(VARCHAR(5), start_time, 108) AS start_time,
                CONVERT(VARCHAR(5), end_time, 108) AS end_time,
                status
         FROM dbo.bookings
         WHERE court_id = ? AND [date] = ? AND ISNULL(status, N'Confirmed') <> N'Cancelled'",
        [$courtId, $date]
    );

    $blocked = dbFetchAll(
        $conn,
        "SELECT CONVERT(VARCHAR(5), start_time, 108) AS start_time,
                CONVERT(VARCHAR(5), end_time, 108) AS end_time,
                reason
         FROM dbo.blocked_slots
         WHERE court_id = ? AND [date] = ?",
        [$courtId, $date]
    );

    $slots = buildHourlyAvailability($bookings, $blocked, 6, 22);
    sqlsrv_close($conn);
    jsonResponse(['ok' => true, 'court' => $court, 'date' => $date, 'slots' => $slots]);
} catch (Throwable $e) {
    sqlsrv_close($conn);
    jsonResponse(['ok' => false, 'error' => 'Failed to check availability.'], 500);
}
