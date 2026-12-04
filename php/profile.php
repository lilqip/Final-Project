<?php
session_start();
require_once dirname(__DIR__) . '/access_control.php';

$conn = getDbConnection();

// Prefer the role stored in the database; fall back to the session if it cannot be read.
$role = normalizeRole((string) ($_SESSION['role'] ?? ''));
if ($conn !== null && isset($_SESSION['acc_id'])) {
    try {
        $role = currentUser($conn)['role'] ?? '';
    } catch (Throwable $e) {
        error_log('Profile role lookup failed: ' . $e->getMessage());
    }
}

$homePage = '../login.html';
if ($role === 'player') {
    $homePage = '../user_main_page.php';
} elseif ($role === 'venue_owner') {
    $homePage = '../court_owner_main_page.php';
}

$venueFlash = $_SESSION['venue_owner_flash'] ?? null;
unset($_SESSION['venue_owner_flash']);
if ($role === 'player' && empty($_SESSION['venue_owner_csrf'])) {
    $_SESSION['venue_owner_csrf'] = bin2hex(random_bytes(32));
}

$account = null;
$error = null;
$success = null;
$profileImage = "images/default-profile.png"; 

if (!isset($_SESSION['acc_id'])) {
    $error = "Please log in to view your account details.";
} elseif ($conn === null) {
    $error = "Unable to connect to the account database.";
} else {
    $imageName = $_SESSION['acc_id'];
    $imageDirectory = "images/profile-pictures";
    $imageExtensions = ["jpg", "png", "gif", "webp"];

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_profile_picture'])) {
        if (!isset($_FILES['profile_picture']) || $_FILES['profile_picture']['error'] === UPLOAD_ERR_NO_FILE) {
            $error = "Choose an image file to upload.";
        } else {
            $upload = $_FILES['profile_picture'];

            if ($upload['error'] !== UPLOAD_ERR_OK) {
                $error = "The image could not be uploaded.";
            } elseif ($upload['size'] > 3 * 1024 * 1024) {
                $error = "Choose an image smaller than 3 MB.";
            } else {
                $imageInfo = getimagesize($upload['tmp_name']);
                $extension = $imageInfo ? str_replace("image/", "", $imageInfo['mime']) : null;

                if ($extension === "jpeg") {
                    $extension = "jpg";
                }

                if (!in_array($extension, $imageExtensions, true)) {
                    $error = "Please upload a valacc_id JPG, PNG, GIF, or WebP image.";
                } else {
                    if (!is_dir($imageDirectory)) {
                        mkdir($imageDirectory, 0755, true);
                    }

                    $destination = $imageDirectory . "/" . $imageName . "." . $extension;

                    if (!move_uploaded_file($upload['tmp_name'], $destination)) {
                        $error = "The image could not be saved. Please try again.";
                    } else {
                        foreach ($imageExtensions as $oldExtension) {
                            if ($oldExtension !== $extension) {
                                $oldImage = $imageDirectory . "/" . $imageName . "." . $oldExtension;
                                if (is_file($oldImage)) unlink($oldImage);
                            }
                        }
                        $success = "Your profile picture has been updated.";
                    }
                }
            }
        }
    }

    foreach ($imageExtensions as $extension) {
        $savedImage = $imageDirectory . "/" . $imageName . "." . $extension;
        if (file_exists($savedImage)) {
            $profileImage = $savedImage . "?v=" . filemtime($savedImage);
            break;
        }
    }

    $sql = "SELECT acc_id, full_name, username, dob, gender, address, phone, email
            FROM Account_Details
            WHERE acc_id = ?";
    $results = sqlsrv_query($conn, $sql, [$_SESSION['acc_id']]);

    if ($results === false) {
        $error = "Unable to load your account details.";
    } else {
        $account = sqlsrv_fetch_array($results, SQLSRV_FETCH_ASSOC);
        if ($account === false) {
            $error = "Unable to load your account details.";
        }
    }
}

if (is_array($account) && isset($account['dob'])) {
    if ($account['dob'] instanceof DateTimeInterface) {
        $dateOfBirth = $account['dob']->format("F j, Y");
    } else {
        $dateOfBirth = (string) $account['dob'];
    }
} else {
    $dateOfBirth = "";
}
?>

<!DOCTYPE html>
<html lang="en">
    <head>
        <title>Account Details</title>
        <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/account-details.css">
    </head>

    <body class="account-page account-details-page">
        
    <nav class="navbar navbar-expand-lg account-navbar">
        <div class="container">
            <a class="navbar-brand" href="<?php echo htmlspecialchars($homePage, ENT_QUOTES, 'UTF-8'); ?>">
                <span class="account-brand-mark"><i class="bi bi-trophy-fill"></i></span>
                Pick &<span class="account-brand-light">Ball</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse"
                    data-bs-target="#accountNavigation" aria-controls="accountNavigation"
                    aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="accountNavigation">
                <div class="navbar-nav ms-auto align-items-lg-center gap-lg-2 py-3 py-lg-0">
                    <?php if ($role === 'venue_owner'): ?>
                        <a class="nav-link account-home-link" href="../court_owner_main_page.php">
                            <i class="bi bi-speedometer2 me-1"></i>Owner Dashboard
                        </a>
                        <a class="nav-link account-home-link" href="../user_main_page.php">
                            <i class="bi bi-search me-1"></i>Book Courts
                        </a>
                        <a class="nav-link account-home-link" href="../open_play.php">
                            <i class="bi bi-people me-1"></i>Open Play
                        </a>
                    <?php else: ?>
                        <a class="nav-link account-home-link" href="<?php echo htmlspecialchars($homePage, ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="bi bi-house-door me-1"></i>Home
                        </a>
                    <?php endif; ?>
                    <a class="nav-link account-home-link" href="../booking_history.php">
                        <i class="bi bi-calendar-check me-1"></i>My Bookings
                    </a>
                    <a class="btn account-logout-link" href="../logout.php">
                        <i class="bi bi-box-arrow-right me-1"></i>Log out
                    </a>
                </div>
            </div>
        </div>
    </nav>

        <main class="container account-main">
            <div class="account-content mx-auto">
                <div class="account-intro">
                    <p class="account-eyebrow mb-2"><i class="bi bi-person-badge me-2"></i>MEMBER ACCOUNT</p>
                    <h1 class="h2 fw-bold mb-2">Your profile, at a glance.</h1>
                    <p class="text-secondary mb-0">Manage your photo and review your personal information.</p>
                </div>

                <?php if ($success !== null): ?>
                    <div class="alert alert-success shadow-sm" role="status">
                        <i class="bi bi-check-circle me-2" aria-hidden="true"></i>
                        <?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <?php if (is_array($venueFlash)): ?>
                    <div class="alert alert-danger shadow-sm" role="alert">
                        <i class="bi bi-exclamation-circle me-2" aria-hidden="true"></i>
                        <?php echo htmlspecialchars((string) $venueFlash['error'], ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <?php if ($error !== null): ?>
                    <div class="alert alert-warning shadow-sm" role="alert">
                        <i class="bi bi-exclamation-circle me-2" aria-hidden="true"></i>
                        <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
            <?php else: ?>
                    <section class="card account-card border-0 shadow-sm">
                        <div class="account-card-banner">
                            <span class="account-banner-label"><i class="bi bi-shield-check me-2"></i>Member profile</span>
                        </div>
                        <div class="card-body p-4 p-md-5">
                            <div class="d-flex flex-column flex-sm-row align-items-center align-items-sm-end gap-3 account-heading">
                                <?php if (!str_contains($profileImage, 'default-profile.png')): ?>
                                    <img src="<?php echo htmlspecialchars($profileImage, ENT_QUOTES, 'UTF-8'); ?>" alt="Profile Picture" class="profile-picture">
                                <?php else: ?>
                                    <div class="profile-picture account-avatar-fallback" role="img" aria-label="Profile picture placeholder">
                                        <?php echo htmlspecialchars(strtoupper(substr((string) (($account['full_name'] ?? '') ?: ($account['username'] ?? 'P')), 0, 1)), ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                <?php endif; ?>
                                <div class="text-center text-sm-start">
                                    <h2 class="h4 fw-bold mb-1"><?php echo htmlspecialchars((string) ($account['full_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></h2>
                                    <p class="text-secondary mb-0">@<?php echo htmlspecialchars((string) ($account['username'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
                                </div>
                                <span class="badge rounded-pill text-bg-light border ms-sm-auto px-3 py-2">
                                    Account #<?php echo htmlspecialchars((string) ($account['acc_id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>

                            <form method="post" action="profile.php" enctype="multipart/form-data" class="profile-picture-form mt-3">
                                <input type="hidden" name="MAX_FILE_SIZE" value="3145728">
                                <label for="profile_picture" class="form-label fw-semibold"><i class="bi bi-camera me-2"></i>Change profile picture</label>
                                <div class="d-flex flex-column flex-sm-row gap-2">
                                    <input class="form-control" id="profile_picture" name="profile_picture" type="file" accept="image/jpeg,image/png,image/gif,image/webp" required>
                                    <button class="btn btn-outline-primary flex-shrink-0" type="submit" name="upload_profile_picture" value="1">
                                        <i class="bi bi-camera me-1" aria-hidden="true"></i>Upload photo
                                    </button>
                                </div>
                                <div class="form-text">JPG, PNG, GIF, or WebP. Maximum file size: 3 MB.</div>
                            </form>

                            <hr class="my-4">
                            <div class="account-information-heading">
                                <span class="account-section-icon"><i class="bi bi-card-list"></i></span>
                                <div><h3 class="h6 fw-bold mb-1">Personal information</h3><p class="mb-0">Your details associated with this account</p></div>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="account-detail">
                                        <span class="account-detail-label"><i class="bi bi-person me-2" aria-hidden="true"></i>Full name</span>
                                        <p class="account-detail-value"><?php echo htmlspecialchars((string) ($account['full_name'] ?? 'Not provided'), ENT_QUOTES, 'UTF-8'); ?></p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="account-detail">
                                        <span class="account-detail-label"><i class="bi bi-calendar3 me-2" aria-hidden="true"></i>Date of birth</span>
                                        <p class="account-detail-value"><?php echo htmlspecialchars($dateOfBirth !== '' ? $dateOfBirth : 'Not provided', ENT_QUOTES, 'UTF-8'); ?></p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="account-detail">
                                        <span class="account-detail-label"><i class="bi bi-gender-ambiguous me-2" aria-hidden="true"></i>Gender</span>
                                        <p class="account-detail-value"><?php echo htmlspecialchars((string) ($account['gender'] ?? 'Not provided'), ENT_QUOTES, 'UTF-8'); ?></p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="account-detail">
                                        <span class="account-detail-label"><i class="bi bi-envelope me-2" aria-hidden="true"></i>Email</span>
                                        <p class="account-detail-value"><?php echo htmlspecialchars((string) ($account['email'] ?? 'Not provided'), ENT_QUOTES, 'UTF-8'); ?></p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="account-detail">
                                        <span class="account-detail-label"><i class="bi bi-telephone me-2" aria-hidden="true"></i>Phone</span>
                                        <p class="account-detail-value"><?php echo htmlspecialchars((string) ($account['phone'] ?? 'Not provided'), ENT_QUOTES, 'UTF-8'); ?></p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="account-detail">
                                        <span class="account-detail-label"><i class="bi bi-geo-alt me-2" aria-hidden="true"></i>Address</span>
                                        <p class="account-detail-value"><?php echo htmlspecialchars((string) ($account['address'] ?? 'Not provided'), ENT_QUOTES, 'UTF-8'); ?></p>
                                    </div>
                                </div>
                            </div>

                            <?php if ($role === 'player'): ?>
                                <hr class="my-4">
                                <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                                    <div>
                                        <h3 class="h6 fw-bold mb-1">Have a court to share?</h3>
                                        <p class="text-secondary mb-0">Register your venue to manage it. You can still book and play.</p>
                                    </div>
                                    <button type="button" class="btn btn-primary flex-shrink-0" data-bs-toggle="modal" data-bs-target="#venueOwnerModal">
                                        <i class="bi bi-buildings me-1" aria-hidden="true"></i>Become a Venue Owner
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </section>
            <?php endif; ?>
            </div>
        </main>

        <?php if ($role === 'player' && $error === null): ?>
            <div class="modal fade" id="venueOwnerModal" tabindex="-1" aria-labelledby="venueOwnerTitle" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form class="modal-content" id="venueOwnerForm" method="post" action="court_owner_registration.php" enctype="multipart/form-data">
                        <div class="modal-header">
                            <h2 class="modal-title h5" id="venueOwnerTitle">Become a Venue Owner</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body d-flex flex-column gap-3">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars((string) $_SESSION['venue_owner_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                            <div>
                                <label for="court_name" class="form-label fw-semibold">Venue name</label>
                                <input class="form-control" type="text" id="court_name" name="court_name" maxlength="150" required
                                       value="<?php echo htmlspecialchars((string) ($venueFlash['court_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                            <div>
                                <label for="location" class="form-label fw-semibold">Location</label>
                                <input class="form-control" type="text" id="location" name="location" maxlength="255" required
                                       value="<?php echo htmlspecialchars((string) ($venueFlash['location'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                            <div>
                                <label for="documents" class="form-label fw-semibold">Court image</label>
                                <input class="form-control" type="file" id="documents" name="documents" accept="image/jpeg,image/png,image/webp" required>
                                <div class="form-text">JPG, PNG, or WebP. Maximum file size: 5 MB.</div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary" id="venueOwnerSubmit">Register venue</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
        <script>
            const venueOwnerForm = document.getElementById('venueOwnerForm');
            if (venueOwnerForm) {
                const submitButton = document.getElementById('venueOwnerSubmit');
                venueOwnerForm.addEventListener('submit', event => {
                    if (submitButton.disabled) {
                        event.preventDefault();
                        return;
                    }
                    submitButton.disabled = true;
                    submitButton.textContent = 'Registering...';
                });
                // Re-enable the button if the browser restores this page from history.
                window.addEventListener('pageshow', () => {
                    submitButton.disabled = false;
                    submitButton.textContent = 'Register venue';
                });
                <?php if (is_array($venueFlash)): ?>
                bootstrap.Modal.getOrCreateInstance(document.getElementById('venueOwnerModal')).show();
                <?php endif; ?>
            }
        </script>

    </body>

</html>