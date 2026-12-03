<?php
session_start();
require_once dirname(__DIR__) . '/db.php';

if (empty($_SESSION['password_change_token'])) {
    $_SESSION['password_change_token'] = bin2hex(random_bytes(32));
}

$conn = getDbConnection();

$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $currentPassword = (string) ($_POST['current_password'] ?? '');
    $newPassword = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['password_change_token'], $csrfToken)) {
        $error = "Your request could not be verified. Please refresh the page and try again.";
    } elseif ($username === '' || $currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
        $error = "Please complete all fields.";
    } elseif (strlen($newPassword) < 8) {
        $error = "Your new password must be at least 8 characters long.";
    } elseif ($newPassword !== $confirmPassword) {
        $error = "The new passwords do not match.";
    } elseif ($conn === null) {
        $error = "Unable to connect to the account database. Please try again later.";
    } else {
        $lookup = sqlsrv_query(
            $conn,
            "SELECT acc_id, user_password FROM Account_Details WHERE username = ?",
            [$username]
        );

        if ($lookup === false) {
            $error = "Unable to verify your account. Please try again later.";
        } else {
            $account = sqlsrv_fetch_array($lookup, SQLSRV_FETCH_ASSOC);

            if ($account === false || $account === null ||
                !hash_equals((string) $account['user_password'], $currentPassword)) {
                $error = "The username or current password is incorrect.";
            } else {
                $update = sqlsrv_query(
                    $conn,
                    "UPDATE Account_Details SET user_password = ? WHERE acc_id = ? AND user_password = ?",
                    [$newPassword, $account['acc_id'], $currentPassword]
                );

                if ($update === false) {
                    $error = "Unable to update your password. Please try again later.";
                } elseif (sqlsrv_rows_affected($update) !== 1) {
                    $error = "Your password was not changed. Please try again.";
                } else {
                    $success = "Your password has been changed.";
                    $_SESSION['password_change_token'] = bin2hex(random_bytes(32));
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Change Password | Pickleball Venue</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <main class="login-page d-flex align-items-center justify-content-center p-3">
        <a class="btn btn-light login-home-link" href="login.html">
            <i class="bi bi-arrow-left me-2" aria-hidden="true"></i>Back to Sign In
        </a>

        <section class="login-card card border-0 shadow-lg">
            <div class="card-body p-4 p-sm-5">
                <p class="login-eyebrow mb-2">PICKLEBALL VENUE</p>
                <h1 class="h3 fw-bold mb-2">Change your password</h1>
                <p class="text-secondary mb-4">Enter your username and current password to set a new password.</p>

                <?php if ($error !== null): ?>
                    <div class="alert alert-danger" role="alert">
                        <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <?php if ($success !== null): ?>
                    <div class="alert alert-success" role="status">
                        <?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?>
                        <a href="login.html" class="alert-link">Sign in with your new password</a>
                    </div>
                <?php endif; ?>

                <form action="replace_password.php" method="post" class="d-flex flex-column gap-3">
                    <input type="hidden" name="csrf_token"
                           value="<?php echo htmlspecialchars($_SESSION['password_change_token'], ENT_QUOTES, 'UTF-8'); ?>">

                    <div>
                        <label for="username" class="form-label small fw-semibold">Username</label>
                        <input type="text" class="form-control" id="username" name="username"
                               autocomplete="username" required>
                    </div>

                    <div>
                        <label for="current_password" class="form-label small fw-semibold">Current password</label>
                        <input type="password" class="form-control" id="current_password" name="current_password"
                               autocomplete="current-password" required>
                    </div>

                    <div>
                        <label for="new_password" class="form-label small fw-semibold">New password</label>
                        <input type="password" class="form-control" id="new_password" name="new_password"
                               minlength="8" autocomplete="new-password" required>
                    </div>

                    <div>
                        <label for="confirm_password" class="form-label small fw-semibold">Confirm new password</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                               minlength="8" autocomplete="new-password" required>
                    </div>

                    <button type="submit" class="btn btn-primary login-submit mt-2">
                        Update password
                        <i class="bi bi-arrow-right ms-2" aria-hidden="true"></i>
                    </button>
                </form>
            </div>
        </section>
    </main>
</body>
</html>