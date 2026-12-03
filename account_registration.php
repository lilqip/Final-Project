<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function returnToRegistration(string $error): void
{
    header('Location: registration.html?' . http_build_query(['error' => $error]));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    returnToRegistration('invalid_request');
}

$fullName = trim((string) ($_POST['full_name'] ?? ''));
$username = trim((string) ($_POST['username'] ?? ''));
$dob = trim((string) ($_POST['dob'] ?? ''));
$gender = trim((string) ($_POST['gender'] ?? ''));
$phone = trim((string) ($_POST['phone'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$address = trim((string) ($_POST['address'] ?? ''));
$password = (string) ($_POST['password'] ?? '');

if ($fullName === '' || $username === '' || $email === '' || $password === '') {
    returnToRegistration('missing_fields');
}
if (strlen($password) < 8) {
    returnToRegistration('password_short');
}

$conn = getDbConnection();
if (!$conn) {
    returnToRegistration('service_unavailable');
}

try {
    $existing = dbFetchOne($conn, "SELECT acc_id FROM Account_Details WHERE username = ? OR email = ?", [$username, $email]);
    if ($existing) {
        sqlsrv_close($conn);
        returnToRegistration('account_exists');
    }

    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
    dbExecute(
        $conn,
        "INSERT INTO Account_Details (full_name, username, dob, gender, phone, email, user_password, roles, address)
         VALUES (?, ?, NULLIF(?, ''), ?, ?, ?, ?, N'player', ?)",
        [$fullName, $username, $dob, $gender, $phone, $email, $hashedPassword, $address]
    );

    sqlsrv_close($conn);
    header('Location: sucess_register.php');
    exit;
} catch (Throwable $e) {
    error_log('Registration error: ' . $e->getMessage());
    sqlsrv_close($conn);
    returnToRegistration('registration_failed');
}
