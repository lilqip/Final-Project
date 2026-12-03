<?php
declare(strict_types=1);

require_once __DIR__ . '/../access_control.php';

$conn = getDbConnection();
if (!$conn) {
    jsonResponse(['ok' => false, 'error' => 'Database unavailable.'], 503);
}

$user = requireRoleApi(['venue_owner'], $conn);
$accId = (int) $user['acc_id'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    try {
        $venues = dbFetchAll($conn, "SELECT venue_id, name, location FROM dbo.Venues WHERE acc_id = ? ORDER BY name ASC", [$accId]);
        $courts = dbFetchAll(
            $conn,
            "SELECT c.court_id, c.venue_id, c.name AS court_name, c.hourly_rate,
                    ISNULL(c.surface_type, N'Hardcourt') AS surface_type,
                    ISNULL(c.is_active, 1) AS is_active,
                    v.name AS venue_name, v.location
             FROM dbo.court c
             INNER JOIN dbo.Venues v ON v.venue_id = c.venue_id
             WHERE v.acc_id = ?
             ORDER BY v.name ASC, c.name ASC",
            [$accId]
        );
        sqlsrv_close($conn);
        jsonResponse(['ok' => true, 'venues' => $venues, 'courts' => $courts]);
    } catch (Throwable $e) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Failed to load venues and courts.'], 500);
    }
}

if ($method === 'POST') {
    $body = readJsonBody();
    $kind = trim((string) ($body['kind'] ?? 'court'));

    if ($kind === 'venue') {
        $name = trim((string) ($body['name'] ?? ''));
        $location = trim((string) ($body['location'] ?? ''));
        if ($name === '' || $location === '') {
            sqlsrv_close($conn);
            jsonResponse(['ok' => false, 'error' => 'Venue name and location are required.'], 400);
        }
        $mgr = dbFetchOne($conn, "SELECT TOP 1 manager_id FROM dbo.venue_owner WHERE acc_id = ?", [$accId]);
        $managerId = $mgr ? (int) $mgr['manager_id'] : null;
        dbExecute(
            $conn,
            "INSERT INTO dbo.Venues (manager_id, name, location, acc_id) VALUES (?, ?, ?, ?)",
            [$managerId, $name, $location, $accId]
        );
        sqlsrv_close($conn);
        jsonResponse(['ok' => true, 'message' => 'Venue created.'], 201);
    }

    $venueId = (int) ($body['venue_id'] ?? 0);
    $courtName = trim((string) ($body['name'] ?? ''));
    $rate = (float) ($body['hourly_rate'] ?? 0);
    $surface = trim((string) ($body['surface_type'] ?? 'Hardcourt'));

    if ($venueId <= 0 || $courtName === '' || $rate < 0) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Valid venue_id, court name, and hourly_rate are required.'], 400);
    }

    $ownsVenue = dbFetchOne($conn, "SELECT venue_id FROM dbo.Venues WHERE venue_id = ? AND acc_id = ?", [$venueId, $accId]);
    if (!$ownsVenue) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Venue not found or not owned by you.'], 403);
    }

    dbExecute(
        $conn,
        "INSERT INTO dbo.court (venue_id, name, hourly_rate, surface_type, is_active) VALUES (?, ?, ?, ?, 1)",
        [$venueId, $courtName, $rate, $surface]
    );
    sqlsrv_close($conn);
    jsonResponse(['ok' => true, 'message' => 'Court added.'], 201);
}

sqlsrv_close($conn);
jsonResponse(['ok' => false, 'error' => 'Method not allowed.'], 405);
