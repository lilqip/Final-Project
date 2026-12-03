<?php
session_start();
require_once dirname(__DIR__) . '/db.php';

function showRegistrationMessage(string $message, int $statusCode = 400): void
{
    http_response_code($statusCode);
    $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>Court registration</title>';
    echo '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">';
    echo '</head><body><main class="container py-5"><div class="alert alert-info" role="status">';
    echo $safeMessage;
    echo '</div><a class="btn btn-outline-primary" href="../court_owner_registration.html">Back to registration</a>';
    echo '</main></body></html>';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    showRegistrationMessage('Submit the court registration form to continue.', 405);
    exit();
}

if (!isset($_SESSION['acc_id'])) {
    showRegistrationMessage('Please log in before registering a court.', 401);
    exit();
}

$courtName = trim((string) ($_POST['court_name'] ?? ''));
$location = trim((string) ($_POST['location'] ?? ''));

if ($courtName === '' || $location === '' || strlen($courtName) > 150 || strlen($location) > 255) {
    showRegistrationMessage('Enter a venue name (up to 150 characters) and location (up to 255 characters).');
    exit();
}

if (!isset($_FILES['documents']) || $_FILES['documents']['error'] !== UPLOAD_ERR_OK) {
    showRegistrationMessage('Choose a court image and try again.');
    exit();
}

$upload = $_FILES['documents'];
if ($upload['size'] <= 0 || $upload['size'] > 5 * 1024 * 1024) {
    showRegistrationMessage('The image must be smaller than 5 MB.');
    exit();
}

$imageInfo = getimagesize($upload['tmp_name']);
$allowedMimeTypes = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
];

if ($imageInfo === false) {
    showRegistrationMessage('Upload a valid JPG, PNG, or WebP image.');
    exit();
}

$mimeType = $imageInfo['mime'] ?? '';
if (!isset($allowedMimeTypes[$mimeType])) {
    showRegistrationMessage('Upload a valid JPG, PNG, or WebP image.');
    exit();
}

$destinationDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'court-owners';
if (!is_dir($destinationDirectory) && !mkdir($destinationDirectory, 0755, true) && !is_dir($destinationDirectory)) {
    error_log('Unable to create the court-owner upload directory.');
    showRegistrationMessage('The image could not be saved. Please try again.', 500);
    exit();
}

$storedFileName = bin2hex(random_bytes(16)) . '.' . $allowedMimeTypes[$mimeType];
$destinationPath = $destinationDirectory . DIRECTORY_SEPARATOR . $storedFileName;
$databasePath = 'uploads/court-owners/' . $storedFileName;

if (!move_uploaded_file($upload['tmp_name'], $destinationPath)) {
    showRegistrationMessage('The image could not be saved. Please try again.', 500);
    exit();
}

$accountId = (int) $_SESSION['acc_id'];
$conn = getDbConnection();

if ($conn === null) {
    unlink($destinationPath);
    showRegistrationMessage('Unable to connect to the registration database.', 500);
    exit();
}

if (!sqlsrv_begin_transaction($conn)) {
    unlink($destinationPath);
    error_log(print_r(sqlsrv_errors(), true));
    sqlsrv_close($conn);
    showRegistrationMessage('The court registration could not be started. Please try again.', 500);
    exit();
}

$roleColumns = [];
foreach (['role', 'roles'] as $candidate) {
    $columnCheck = sqlsrv_query(
        $conn,
        "SELECT CASE WHEN COL_LENGTH('Account_Details', '$candidate') IS NULL THEN 0 ELSE 1 END AS has_role"
    );
    if ($columnCheck === false) {
        error_log(print_r(sqlsrv_errors(), true));
        sqlsrv_rollback($conn);
        sqlsrv_close($conn);
        unlink($destinationPath);
        showRegistrationMessage('The account role could not be checked. Please try again.', 500);
        exit();
    }

    $columnResult = sqlsrv_fetch_array($columnCheck, SQLSRV_FETCH_ASSOC);
    sqlsrv_free_stmt($columnCheck);
    if ($columnResult !== false && (int) $columnResult['has_role'] === 1) {
        $roleColumns[] = $candidate;
    }
}

if ($roleColumns === []) {
    sqlsrv_rollback($conn);
    sqlsrv_close($conn);
    unlink($destinationPath);
    showRegistrationMessage('Court owner registration is unavailable until the account role column is configured.', 503);
    exit();
}

foreach ($roleColumns as $roleColumn) {
    $roleUpdate = sqlsrv_query(
        $conn,
        'UPDATE Account_Details SET ' . $roleColumn . ' = ? WHERE acc_id = ?',
        ['venue_owner', $accountId]
    );
    if ($roleUpdate === false || sqlsrv_rows_affected($roleUpdate) !== 1) {
        error_log(print_r(sqlsrv_errors(), true));
        if ($roleUpdate !== false) {
            sqlsrv_free_stmt($roleUpdate);
        }
        sqlsrv_rollback($conn);
        sqlsrv_close($conn);
        unlink($destinationPath);
        showRegistrationMessage('Your account role could not be updated. Please try again.', 500);
        exit();
    }
    sqlsrv_free_stmt($roleUpdate);
}

$documentInsert = sqlsrv_query(
    $conn,
    'INSERT INTO Documents (acc_id, file_name, file_path, uploaded_date)
     VALUES (?, ?, ?, GETDATE())',
    [$accountId, $storedFileName, $databasePath]
);
if ($documentInsert === false) {
    error_log(print_r(sqlsrv_errors(), true));
    sqlsrv_rollback($conn);
    sqlsrv_close($conn);
    unlink($destinationPath);
    showRegistrationMessage('The court image could not be recorded. Please try again.', 500);
    exit();
}
sqlsrv_free_stmt($documentInsert);

$venueInsert = sqlsrv_query(
    $conn,
    'INSERT INTO Venues (acc_id, venue_name, location) VALUES (?, ?, ?)',
    [$accountId, $courtName, $location]
);
if ($venueInsert === false) {
    error_log(print_r(sqlsrv_errors(), true));
    sqlsrv_rollback($conn);
    sqlsrv_close($conn);
    unlink($destinationPath);
    showRegistrationMessage('The venue details could not be recorded. Please try again.', 500);
    exit();
}
sqlsrv_free_stmt($venueInsert);

if (!sqlsrv_commit($conn)) {
    error_log(print_r(sqlsrv_errors(), true));
    sqlsrv_rollback($conn);
    sqlsrv_close($conn);
    unlink($destinationPath);
    showRegistrationMessage('The court registration could not be completed. Please try again.', 500);
    exit();
}

sqlsrv_close($conn);
$_SESSION['role'] = 'venue_owner';

showRegistrationMessage(
    'Court registration completed successfully. Your court image, venue details, and venue-owner role have been saved.',
    200
);