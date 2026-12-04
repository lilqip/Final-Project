<?php
declare(strict_types=1);

require_once __DIR__ . '/../access_control.php';

$conn = getDbConnection();
if (!$conn) {
    jsonResponse(['ok' => false, 'error' => 'Database unavailable.'], 503);
}

$user = requireAuthApi($conn);

$q = trim((string) ($_GET['q'] ?? ''));
$location = trim((string) ($_GET['location'] ?? ''));
$courtName = trim((string) ($_GET['court_name'] ?? ''));

$sql = "SELECT c.court_id, c.venue_id, c.name AS court_name, c.hourly_rate,
               ISNULL(c.surface_type, N'Hardcourt') AS surface_type,
               v.name AS venue_name, v.location AS venue_location,
               CASE WHEN v.acc_id = ? THEN 1 ELSE 0 END AS is_own_venue
        FROM dbo.court c
        INNER JOIN dbo.Venues v ON v.venue_id = c.venue_id
        WHERE ISNULL(c.is_active, 1) = 1";
$params = [(int) $user['acc_id']];

if ($q !== '') {
    $sql .= " AND (c.name LIKE ? OR v.name LIKE ? OR v.location LIKE ?)";
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($location !== '') {
    $sql .= " AND v.location LIKE ?";
    $params[] = '%' . $location . '%';
}
if ($courtName !== '') {
    $sql .= " AND c.name LIKE ?";
    $params[] = '%' . $courtName . '%';
}

$sql .= " ORDER BY v.name ASC, c.name ASC";

try {
    $courts = dbFetchAll($conn, $sql, $params);
    sqlsrv_close($conn);
    jsonResponse(['ok' => true, 'courts' => $courts]);
} catch (Throwable $e) {
    sqlsrv_close($conn);
    jsonResponse(['ok' => false, 'error' => 'Failed to load courts.'], 500);
}
