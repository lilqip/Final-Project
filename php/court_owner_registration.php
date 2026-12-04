<?php
declare(strict_types=1);

/**
 * Upgrades the logged-in player to a venue owner.
 * Submitted by the "Become a Venue Owner" form in profile.php.
 */
require_once dirname(__DIR__) . '/access_control.php';

function redirectTo(string $location): void
{
    header('Location: ' . $location, true, 303);
    exit();
}

function returnToProfile(string $message, string $venueName = '', string $location = ''): void
{
    $_SESSION['venue_owner_flash'] = [
        'error' => $message,
        'court_name' => $venueName,
        'location' => $location,
    ];
    redirectTo('profile.php');
}

ensureSessionStarted();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectTo('profile.php');
}

if (!isset($_SESSION['acc_id'])) {
    redirectTo('../login.html?error=auth_required');
}

// PHP empties $_POST and $_FILES when a request is larger than post_max_size.
if ($_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    returnToProfile('The image must be smaller than 5 MB.');
}

$conn = getDbConnection();
if (!$conn) {
    returnToProfile('Unable to connect to the registration database.');
}

// The role is read from the database, never from the form or a stale session.
try {
    $user = currentUser($conn);
    $roleColumn = getAccountRoleColumn($conn);
} catch (Throwable $e) {
    error_log('Venue owner role check failed: ' . $e->getMessage());
    returnToProfile('The account role could not be checked. Please try again.');
}

if ($user === null) {
    redirectTo('../login.html?error=auth_required');
}

// A repeat submission after a successful upgrade ends up here and writes nothing.
if ($user['role'] === 'venue_owner') {
    redirectTo('../court_owner_main_page.php');
}

if ($user['role'] !== 'player') {
    returnToProfile('Only player accounts can register as a venue owner.');
}

$venueName = trim((string) ($_POST['court_name'] ?? ''));
$location = trim((string) ($_POST['location'] ?? ''));

$expectedToken = (string) ($_SESSION['venue_owner_csrf'] ?? '');
$submittedToken = $_POST['csrf_token'] ?? '';
if ($expectedToken === '' || !is_string($submittedToken) || !hash_equals($expectedToken, $submittedToken)) {
    returnToProfile('Your request could not be verified. Please try again.', $venueName, $location);
}

if ($venueName === '' || $location === '' || strlen($venueName) > 150 || strlen($location) > 255) {
    returnToProfile('Enter a venue name (up to 150 characters) and location (up to 255 characters).', $venueName, $location);
}

$upload = $_FILES['documents'] ?? null;
$uploadError = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
    returnToProfile('The image must be smaller than 5 MB.', $venueName, $location);
}
if ($uploadError !== UPLOAD_ERR_OK) {
    returnToProfile('Choose a court image and try again.', $venueName, $location);
}

if ($upload['size'] <= 0 || $upload['size'] > 5 * 1024 * 1024) {
    returnToProfile('The image must be smaller than 5 MB.', $venueName, $location);
}

$allowedMimeTypes = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
];

$imageInfo = getimagesize($upload['tmp_name']);
$mimeType = $imageInfo === false ? '' : ($imageInfo['mime'] ?? '');
if (!isset($allowedMimeTypes[$mimeType])) {
    returnToProfile('Upload a valid JPG, PNG, or WebP image.', $venueName, $location);
}

$destinationDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'court-owners';
if (!is_dir($destinationDirectory) && !mkdir($destinationDirectory, 0755, true) && !is_dir($destinationDirectory)) {
    error_log('Unable to create the court-owner upload directory.');
    returnToProfile('The image could not be saved. Please try again.', $venueName, $location);
}

$storedFileName = bin2hex(random_bytes(16)) . '.' . $allowedMimeTypes[$mimeType];
$destinationPath = $destinationDirectory . DIRECTORY_SEPARATOR . $storedFileName;
$databasePath = 'uploads/court-owners/' . $storedFileName;

if (!move_uploaded_file($upload['tmp_name'], $destinationPath)) {
    returnToProfile('The image could not be saved. Please try again.', $venueName, $location);
}

$accountId = (int) $user['acc_id'];

if (!sqlsrv_begin_transaction($conn)) {
    unlink($destinationPath);
    error_log(print_r(sqlsrv_errors(), true));
    returnToProfile('The court registration could not be started. Please try again.', $venueName, $location);
}

try {
    // Only a row that is still 'player' changes, so concurrent submissions cannot both succeed.
    $updated = dbExecute(
        $conn,
        "UPDATE Account_Details SET {$roleColumn} = N'venue_owner'
         WHERE acc_id = ? AND LOWER(LTRIM(RTRIM({$roleColumn}))) = N'player'",
        [$accountId]
    );
    if ($updated !== 1) {
        throw new RuntimeException('The account is no longer a player.');
    }

    $manager = dbFetchOne($conn, 'SELECT TOP 1 manager_id FROM dbo.venue_owner WHERE acc_id = ?', [$accountId]);
    if ($manager === null) {
        $manager = dbFetchOne(
            $conn,
            "INSERT INTO dbo.venue_owner (roles, name, acc_id)
             OUTPUT INSERTED.manager_id
             VALUES (N'venue_owner', ?, ?)",
            [(string) ($user['full_name'] ?: $user['username']), $accountId]
        );
    }
    if ($manager === null) {
        throw new RuntimeException('The venue owner record was not created.');
    }

    dbExecute(
        $conn,
        'INSERT INTO dbo.Venues (manager_id, name, location, acc_id) VALUES (?, ?, ?, ?)',
        [(int) $manager['manager_id'], $venueName, $location, $accountId]
    );

    dbExecute(
        $conn,
        'INSERT INTO dbo.Documents (acc_id, file_name, file_path, uploaded_date) VALUES (?, ?, ?, GETDATE())',
        [$accountId, $storedFileName, $databasePath]
    );

    if (!sqlsrv_commit($conn)) {
        throw new RuntimeException('Commit failed: ' . print_r(sqlsrv_errors(), true));
    }
} catch (Throwable $e) {
    sqlsrv_rollback($conn);
    sqlsrv_close($conn);
    unlink($destinationPath);
    error_log('Venue owner registration failed: ' . $e->getMessage());
    returnToProfile('The court registration could not be completed. Please try again.', $venueName, $location);
}

sqlsrv_close($conn);
$_SESSION['role'] = 'venue_owner';
unset($_SESSION['venue_owner_csrf'], $_SESSION['venue_owner_flash']);
redirectTo('../court_owner_main_page.php');
