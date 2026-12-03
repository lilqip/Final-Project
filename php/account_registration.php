<?php
session_start();
require_once dirname(__DIR__) . '/db.php';

function returnToRegistration(string $error): void
{
    header('Location: ../registration.html?error=' . rawurlencode($error));
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    returnToRegistration('invalid_request');
}

$fullName = trim((string) ($_POST['full_name'] ?? ''));
$username = trim((string) ($_POST['username'] ?? ''));
$birthday = trim((string) ($_POST['dob'] ?? ''));
$gender = trim((string) ($_POST['gender'] ?? ''));
$address = trim((string) ($_POST['address'] ?? ''));
$phone = trim((string) ($_POST['phone'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$password = (string) ($_POST['user_password'] ?? '');

if (
    $fullName === '' || $username === '' || $birthday === '' || $gender === '' ||
    $address === '' || $phone === '' || $email === '' || $password === ''
) {
    returnToRegistration('missing_fields');
}

if (strlen($fullName) > 100 || strlen($username) > 50 || strlen($address) > 255 ||
    strlen($phone) > 30 || strlen($email) > 255 || strlen($password) > 255) {
    returnToRegistration('invalid_length');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^\d{10,15}$/', preg_replace('/\D/', '', $phone))) {
    returnToRegistration('invalid_contact');
}

$dob = DateTime::createFromFormat('Y-m-d', $birthday);
$dobErrors = DateTime::getLastErrors();
if (
    $dob === false ||
    ($dobErrors !== false && ($dobErrors['warning_count'] > 0 || $dobErrors['error_count'] > 0)) ||
    $dob > new DateTime('today')
) {
    returnToRegistration('invalid_birthdate');
}

if (strlen($password) < 8) {
    returnToRegistration('password_short');
}

$conn = getDbConnection();

if ($conn === null) {
    returnToRegistration('service_unavailable');
}

$duplicate = sqlsrv_query(
    $conn,
    'SELECT acc_id FROM Account_Details WHERE username = ? OR email = ?',
    [$username, $email]
);
if ($duplicate === false) {
    sqlsrv_close($conn);
    error_log(print_r(sqlsrv_errors(), true));
    returnToRegistration('service_unavailable');
}
$existingAccount = sqlsrv_fetch_array($duplicate, SQLSRV_FETCH_ASSOC);
sqlsrv_free_stmt($duplicate);
if ($existingAccount !== false && $existingAccount !== null) {
    sqlsrv_close($conn);
    returnToRegistration('account_exists');
}

$roleColumn = null;
foreach (['role', 'roles'] as $candidate) {
    $columnCheck = sqlsrv_query(
        $conn,
        "SELECT CASE WHEN COL_LENGTH('Account_Details', '$candidate') IS NULL THEN 0 ELSE 1 END AS has_role"
    );
    $column = $columnCheck ? sqlsrv_fetch_array($columnCheck, SQLSRV_FETCH_ASSOC) : false;
    if ($columnCheck) {
        sqlsrv_free_stmt($columnCheck);
    }
    if ($column !== false && $column !== null && (int) $column['has_role'] === 1) {
        $roleColumn = $candidate;
        break;
    }
}

if ($roleColumn === null) {
    $columns = 'full_name, username, dob, gender, phone, email, user_password, address';
    $placeholders = '?, ?, ?, ?, ?, ?, ?, ?';
    $parameters = [$fullName, $username, $birthday, $gender, $phone, $email, $password, $address];
} else {
    $columns = 'full_name, username, dob, gender, phone, email, user_password, address, ' . $roleColumn;
    $placeholders = '?, ?, ?, ?, ?, ?, ?, ?, ?';
    $parameters = [$fullName, $username, $birthday, $gender, $phone, $email, $password, $address, 'player'];
}

$sql = 'INSERT INTO Account_Details (' . $columns . ') VALUES (' . $placeholders . ')';
$result = sqlsrv_query($conn, $sql, $parameters);

if ($result === false) {
    sqlsrv_close($conn);
    error_log(print_r(sqlsrv_errors(), true));
    returnToRegistration('registration_failed');
}

sqlsrv_free_stmt($result);
sqlsrv_close($conn);
session_regenerate_id(true);
header('Location: sucess_register.php');
exit();

