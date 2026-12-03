<?php
session_start();
require_once dirname(__DIR__) . '/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function respondWithError(string $message, int $statusCode): void
{
    http_response_code($statusCode);
    echo json_encode(['error' => $message]);
    exit();
}

if (!isset($_SESSION['acc_id'])) {
    respondWithError('Please log in to view venue listings.', 401);
}

$accountId = (int) $_SESSION['acc_id'];
$conn = getDbConnection();

if ($conn === null) {
    respondWithError('Venue listings are temporarily unavailable.', 500);
}

$roleColumn = null;
foreach (['role', 'roles'] as $candidate) {
    $roleCheck = sqlsrv_query(
        $conn,
        "SELECT CASE WHEN COL_LENGTH('dbo.Account_Details', '$candidate') IS NULL THEN 0 ELSE 1 END AS has_role"
    );
    if ($roleCheck === false) {
        error_log(print_r(sqlsrv_errors(), true));
        sqlsrv_close($conn);
        respondWithError('Unable to verify your account role.', 500);
    }

    $roleResult = sqlsrv_fetch_array($roleCheck, SQLSRV_FETCH_ASSOC);
    sqlsrv_free_stmt($roleCheck);
    if ($roleResult !== false && (int) $roleResult['has_role'] === 1) {
        $roleColumn = $candidate;
        break;
    }
}

if ($roleColumn === null) {
    sqlsrv_close($conn);
    respondWithError('Venue-owner access is not configured.', 503);
}

$roleQuery = sqlsrv_query(
    $conn,
    'SELECT ' . $roleColumn . ' AS account_role FROM dbo.Account_Details WHERE acc_id = ?',
    [$accountId]
);
if ($roleQuery === false) {
    error_log(print_r(sqlsrv_errors(), true));
    sqlsrv_close($conn);
    respondWithError('Unable to verify your account role.', 500);
}

$account = sqlsrv_fetch_array($roleQuery, SQLSRV_FETCH_ASSOC);
sqlsrv_free_stmt($roleQuery);
if ($account === false || $account === null
    || strcasecmp(trim((string) ($account['account_role'] ?? '')), 'venue_owner') !== 0) {
    sqlsrv_close($conn);
    respondWithError('Venue listings are only available to venue owners.', 403);
}

$listingsQuery = sqlsrv_query(
    $conn,
    'SELECT listing_id, listing_type, listing_name, location,
            CONVERT(varchar(10), listing_date, 23) AS listing_date,
            CONVERT(varchar(5), start_time, 108) AS start_time,
            CONVERT(varchar(5), end_time, 108) AS end_time,
            price, player_capacity
     FROM dbo.court_owner_listings
     WHERE acc_id = ?
     ORDER BY listing_date, start_time, listing_name',
    [$accountId]
);
if ($listingsQuery === false) {
    error_log(print_r(sqlsrv_errors(), true));
    sqlsrv_close($conn);
    respondWithError('Unable to load venue listings.', 500);
}

$listings = [];
while (true) {
    $listing = sqlsrv_fetch_array($listingsQuery, SQLSRV_FETCH_ASSOC);
    if ($listing === null) {
        break;
    }
    if ($listing === false) {
        error_log(print_r(sqlsrv_errors(), true));
        sqlsrv_free_stmt($listingsQuery);
        sqlsrv_close($conn);
        respondWithError('Unable to load venue listings.', 500);
    }

    $listings[] = [
        'id' => (int) $listing['listing_id'],
        'type' => (string) $listing['listing_type'],
        'name' => (string) $listing['listing_name'],
        'location' => (string) $listing['location'],
        'date' => (string) $listing['listing_date'],
        'start' => (string) $listing['start_time'],
        'end' => (string) $listing['end_time'],
        'price' => (string) $listing['price'],
        'capacity' => (int) $listing['player_capacity'],
    ];
}

sqlsrv_free_stmt($listingsQuery);
sqlsrv_close($conn);

echo json_encode(['listings' => $listings], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
