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
    try {
        $rows = dbFetchAll(
            $conn,
            "SELECT op.open_play_id, op.court_id, op.title, op.description,
                    op.[date],
                    CONVERT(VARCHAR(5), op.start_time, 108) AS start_time,
                    CONVERT(VARCHAR(5), op.end_time, 108) AS end_time,
                    op.max_slots, op.price, op.status,
                    c.name AS court_name, v.name AS venue_name, v.location,
                    ISNULL((SELECT SUM(sr.slots_reserved) FROM dbo.slots_reserved sr WHERE sr.open_play_id = op.open_play_id AND ISNULL(sr.status, N'Joined') <> N'Left'), 0) AS slots_taken
             FROM dbo.open_play op
             INNER JOIN dbo.court c ON c.court_id = op.court_id
             INNER JOIN dbo.Venues v ON v.venue_id = c.venue_id
             WHERE v.acc_id = ?
             ORDER BY op.[date] ASC, op.start_time ASC",
            [$accId]
        );
        sqlsrv_close($conn);
        jsonResponse(['ok' => true, 'sessions' => $rows]);
    } catch (Throwable $e) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Failed to load manager open play sessions.'], 500);
    }
}

$body = readJsonBody();

if ($method === 'POST') {
    $courtId = (int) ($body['court_id'] ?? 0);
    $title = trim((string) ($body['title'] ?? ''));
    $description = trim((string) ($body['description'] ?? ''));
    $date = trim((string) ($body['date'] ?? ''));
    $startTime = trim((string) ($body['start_time'] ?? ''));
    $endTime = trim((string) ($body['end_time'] ?? ''));
    $maxSlots = (int) ($body['max_slots'] ?? 8);
    $price = (float) ($body['price'] ?? 0);

    if ($courtId <= 0 || $title === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $startTime === '' || $endTime === '' || $maxSlots < 1 || $price < 0) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Missing or invalid open play fields.'], 400);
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

    $court = dbFetchOne(
        $conn,
        "SELECT c.court_id, c.venue_id FROM dbo.court c INNER JOIN dbo.Venues v ON v.venue_id = c.venue_id WHERE c.court_id = ? AND v.acc_id = ?",
        [$courtId, $accId]
    );
    if (!$court) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Court not found or not owned by you.'], 403);
    }

    dbExecute(
        $conn,
        "INSERT INTO dbo.open_play (court_id, venue_id, acc_id, title, description, [date], start_time, end_time, max_slots, price, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, N'Scheduled')",
        [$courtId, (int) $court['venue_id'], $accId, $title, $description, $date, $startTime, $endTime, $maxSlots, $price]
    );
    sqlsrv_close($conn);
    jsonResponse(['ok' => true, 'message' => 'Open Play session created.'], 201);
}

if ($method === 'PUT') {
    $openPlayId = (int) ($body['open_play_id'] ?? 0);
    $courtId = (int) ($body['court_id'] ?? 0);
    $title = trim((string) ($body['title'] ?? ''));
    $description = trim((string) ($body['description'] ?? ''));
    $date = trim((string) ($body['date'] ?? ''));
    $startTime = trim((string) ($body['start_time'] ?? ''));
    $endTime = trim((string) ($body['end_time'] ?? ''));
    $maxSlots = (int) ($body['max_slots'] ?? 8);
    $price = (float) ($body['price'] ?? 0);

    if ($openPlayId <= 0 || $courtId <= 0 || $title === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Invalid update payload.'], 400);
    }

    $affected = dbExecute(
        $conn,
        "UPDATE op
         SET op.court_id = ?, op.title = ?, op.description = ?, op.[date] = ?, op.start_time = ?, op.end_time = ?, op.max_slots = ?, op.price = ?
         FROM dbo.open_play op
         INNER JOIN dbo.court c ON c.court_id = op.court_id
         INNER JOIN dbo.Venues v ON v.venue_id = c.venue_id
         WHERE op.open_play_id = ? AND v.acc_id = ?",
        [$courtId, $title, $description, $date, $startTime, $endTime, $maxSlots, $price, $openPlayId, $accId]
    );
    sqlsrv_close($conn);
    if ($affected === 0) {
        jsonResponse(['ok' => false, 'error' => 'Open Play session not found.'], 404);
    }
    jsonResponse(['ok' => true, 'message' => 'Open Play session updated.']);
}

if ($method === 'DELETE') {
    $openPlayId = (int) ($body['open_play_id'] ?? ($_GET['open_play_id'] ?? 0));
    if ($openPlayId <= 0) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'open_play_id is required.'], 400);
    }

    $affected = dbExecute(
        $conn,
        "DELETE op
         FROM dbo.open_play op
         INNER JOIN dbo.court c ON c.court_id = op.court_id
         INNER JOIN dbo.Venues v ON v.venue_id = c.venue_id
         WHERE op.open_play_id = ? AND v.acc_id = ?",
        [$openPlayId, $accId]
    );
    sqlsrv_close($conn);
    if ($affected === 0) {
        jsonResponse(['ok' => false, 'error' => 'Open Play session not found.'], 404);
    }
    jsonResponse(['ok' => true, 'message' => 'Open Play session deleted.']);
}

sqlsrv_close($conn);
jsonResponse(['ok' => false, 'error' => 'Method not allowed.'], 405);
