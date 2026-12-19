<?php

declare(strict_types=1);

session_start();

require_once dirname(__DIR__) . "/config/database.php";

/*
|--------------------------------------------------------------------------
| AUTHENTICATION
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION["user"])) {
    header("Location: ../auth/login.php");
    exit;
}

$userId = (int)($_SESSION["user"]["id"] ?? 0);

if ($userId <= 0) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| HELPER
|--------------------------------------------------------------------------
*/

function e(mixed $value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

/*
|--------------------------------------------------------------------------
| MESSAGE
|--------------------------------------------------------------------------
*/

$success = "";
$error = "";

if (empty($_SESSION['profile_csrf'])) {
    $_SESSION['profile_csrf'] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| GET USER FROM DATABASE
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->prepare("
        SELECT
            id,
            name,
            email,
            role,
            phone,
            avatar_url,
            created_at
        FROM users
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$userId]);

    $dbUser = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$dbUser) {
        session_destroy();

        header("Location: ../auth/login.php");
        exit;
    }

} catch (PDOException $e) {

    error_log(
        "Profile load error: " . $e->getMessage()
    );

    die("Unable to load profile.");
}

/*
|--------------------------------------------------------------------------
| UPDATE PROFILE
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submittedToken = (string)($_POST['csrf'] ?? '');
    if (!hash_equals((string)$_SESSION['profile_csrf'], $submittedToken)) {
        $error = 'Your form session expired. Please refresh the page and try again.';
    } else {

    $action = $_POST["action"] ?? "";

    /*
    |--------------------------------------------------------------------------
    | UPDATE NAME / EMAIL
    |--------------------------------------------------------------------------
    */

    if ($action === "update_profile") {

        $name  = trim((string)($_POST["name"] ?? ""));
        $email = trim((string)($_POST["email"] ?? ""));
        $phone = trim((string)($_POST["phone"] ?? ""));

        if ($name === "") {

            $error = "Name is required.";

        } elseif ($email === "") {

            $error = "Email is required.";

        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $error = "Please enter a valid email address.";

        } else {

            try {

                /*
                |--------------------------------------------------------------------------
                | CHECK DUPLICATE EMAIL
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    SELECT id
                    FROM users
                    WHERE email = ?
                    AND id != ?
                    LIMIT 1
                ");

                $stmt->execute([
                    $email,
                    $userId
                ]);

                if ($stmt->fetch()) {

                    $error =
                        "This email is already used by another account.";

                } else {

                    /*
                    |--------------------------------------------------------------------------
                    | UPDATE
                    |--------------------------------------------------------------------------
                    */

                    $stmt = $pdo->prepare("
                        UPDATE users
                        SET
                            name = ?,
                            email = ?,
                            phone = ?
                        WHERE id = ?
                    ");

                    $stmt->execute([
                        $name,
                        $email,
                        $phone,
                        $userId
                    ]);

                    /*
                    |--------------------------------------------------------------------------
                    | UPDATE SESSION
                    |--------------------------------------------------------------------------
                    */

                    $_SESSION["user"]["name"]  = $name;
                    $_SESSION["user"]["email"] = $email;
                    $_SESSION["user"]["phone"] = $phone;

                    $success =
                        "Your profile has been updated successfully.";

                    /*
                    |--------------------------------------------------------------------------
                    | REFRESH DATABASE USER
                    |--------------------------------------------------------------------------
                    */

                    $stmt = $pdo->prepare("
                        SELECT
                            id,
                            name,
                            email,
                            phone,
                            role,
                            avatar_url,
                            created_at
                        FROM users
                        WHERE id = ?
                        LIMIT 1
                    ");

                    $stmt->execute([$userId]);

                    $dbUser =
                        $stmt->fetch(PDO::FETCH_ASSOC);
                }

            } catch (PDOException $e) {

                error_log(
                    "Profile update error: " .
                    $e->getMessage()
                );

                $error =
                    "Unable to update profile.";
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | UPLOAD PROFILE PHOTO
    |--------------------------------------------------------------------------
    */

    if ($action === "upload_avatar") {
        $file = $_FILES['avatar'] ?? null;
        if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $error = 'Please choose a photo to upload.';
        } elseif ((int)$file['size'] > 3 * 1024 * 1024) {
            $error = 'Photo must be smaller than 3 MB.';
        } elseif (!is_uploaded_file((string)$file['tmp_name'])) {
            $error = 'Invalid uploaded file.';
        } else {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $extension = $extensions[$mime] ?? null;
            $dimensions = @getimagesize($file['tmp_name']);
            if (!$extension || !$dimensions || $dimensions[0] > 6000 || $dimensions[1] > 6000) {
                $error = 'Use a valid JPG, PNG or WEBP image (maximum 6000 × 6000 pixels).';
            } else {
                $avatarDir = dirname(__DIR__) . '/uploads/avatars';
                if (!is_dir($avatarDir) && !@mkdir($avatarDir, 0755, true)) {
                    $error = 'Cannot create avatar folder. Check server permissions.';
                } elseif (!is_writable($avatarDir)) {
                    $error = 'Avatar folder is not writable by the web server.';
                } else {
                    $fileName = 'user_' . $userId . '_' . bin2hex(random_bytes(12)) . '.' . $extension;
                    $destination = $avatarDir . '/' . $fileName;
                    if (!move_uploaded_file($file['tmp_name'], $destination)) {
                        $error = 'Unable to save your profile photo.';
                    } else {
                        $oldAvatar = (string)($dbUser['avatar_url'] ?? '');
                        try {
                            $avatarPath = 'avatars/' . $fileName;
                            $stmt = $pdo->prepare('UPDATE users SET avatar_url = ? WHERE id = ?');
                            $stmt->execute([$avatarPath, $userId]);
                            $dbUser['avatar_url'] = $avatarPath;
                            $_SESSION['user']['avatar_url'] = $avatarPath;
                            if (preg_match('~^avatars/[a-zA-Z0-9_.-]+$~', $oldAvatar)) {
                                $oldFile = dirname(__DIR__) . '/uploads/' . $oldAvatar;
                                if (is_file($oldFile)) @unlink($oldFile);
                            }
                            $success = 'Your profile photo has been updated.';
                        } catch (Throwable $uploadError) {
                            @unlink($destination);
                            error_log('Avatar update error: ' . $uploadError->getMessage());
                            $error = 'Unable to update your profile photo. Please try again.';
                        }
                    }
                }
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CHANGE PASSWORD
    |--------------------------------------------------------------------------
    */

    if ($action === "change_password") {

        $currentPassword =
            (string)($_POST["current_password"] ?? "");

        $newPassword =
            (string)($_POST["new_password"] ?? "");

        $confirmPassword =
            (string)($_POST["confirm_password"] ?? "");

        if ($currentPassword === "") {

            $error =
                "Please enter your current password.";

        } elseif ($newPassword === "") {

            $error =
                "Please enter a new password.";

        } elseif (strlen($newPassword) < 6) {

            $error =
                "New password must contain at least 6 characters.";

        } elseif ($newPassword !== $confirmPassword) {

            $error =
                "New password and confirmation password do not match.";

        } else {

            try {

                /*
                |--------------------------------------------------------------------------
                | GET PASSWORD
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    SELECT password
                    FROM users
                    WHERE id = ?
                    LIMIT 1
                ");

                $stmt->execute([$userId]);

                $passwordUser =
                    $stmt->fetch(PDO::FETCH_ASSOC);

                if (
                    !$passwordUser ||
                    !password_verify(
                        $currentPassword,
                        $passwordUser["password"]
                    )
                ) {

                    $error =
                        "Current password is incorrect.";

                } else {

                    /*
                    |--------------------------------------------------------------------------
                    | HASH NEW PASSWORD
                    |--------------------------------------------------------------------------
                    */

                    $hashedPassword =
                        password_hash(
                            $newPassword,
                            PASSWORD_DEFAULT
                        );

                    /*
                    |--------------------------------------------------------------------------
                    | UPDATE PASSWORD
                    |--------------------------------------------------------------------------
                    */

                    $stmt = $pdo->prepare("
                        UPDATE users
                        SET password = ?
                        WHERE id = ?
                    ");

                    $stmt->execute([
                        $hashedPassword,
                        $userId
                    ]);

                    $success =
                        "Your password has been changed successfully.";
                }

            } catch (PDOException $e) {

                error_log(
                    "Password update error: " .
                    $e->getMessage()
                );

                $error =
                    "Unable to change password.";
            }
        }
    }
    }
}

/*
|--------------------------------------------------------------------------
| USER DATA
|--------------------------------------------------------------------------
*/

$userName =
    $dbUser["name"] ??
    "User";

$userEmail =
    $dbUser["email"] ??
    "";

$userPhone = $dbUser["phone"] ?? "";

$userRole =
    $dbUser["role"] ??
    "user";

$_SESSION["user"]["avatar_url"] = (string)($dbUser["avatar_url"] ?? "");
$_SESSION["user"]["name"] = (string)$userName;
$_SESSION["user"]["email"] = (string)$userEmail;

$createdAt =
    $dbUser["created_at"] ??
    "";

$initial =
    strtoupper(
        substr(
            (string)$userName,
            0,
            1
        )
    );

/*
|--------------------------------------------------------------------------
| MEMBER DATE
|--------------------------------------------------------------------------
*/

$memberSince = "-";

if ($createdAt !== "") {

    $timestamp =
        strtotime($createdAt);

    if ($timestamp !== false) {

        $memberSince =
            date(
                "M d, Y",
                $timestamp
            );
    }
}

?>
<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        My Profile - We Booking
    </title>

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com">

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
    :root {

        --primary: #2563eb;
        --primary-dark: #1d4ed8;

        --dark: #0f172a;
        --muted: #64748b;

        --light: #f8fafc;
        --white: #ffffff;

        --border: var(--line);

        --green: #16a34a;
        --red: #dc2626;

        --shadow:
            0 10px 35px rgba(15, 23, 42, .07);

        --radius: 20px;
    }

    * {
        box-sizing: border-box;
        margin: 0;
        padding: 0;
    }

    body {

        font-family:
            "Plus Jakarta Sans",
            sans-serif;

        background:
            var(--light);

        color:
            var(--dark);

        min-height:
            100vh;
    }

    a {
        text-decoration: none;
        color: inherit;
    }

    button,
    input {
        font-family: inherit;
    }

    .container {

        width:
            min(1180px,
                calc(100% - 40px));

        margin:
            auto;
    }

    /*
    |--------------------------------------------------------------------------
    | NAVBAR
    |--------------------------------------------------------------------------
    */

    .navbar {

        position:
            sticky;

        top:
            0;

        z-index:
            1000;

        background:
            rgba(255, 255, 255, .94);

        backdrop-filter:
            blur(15px);

        border-bottom:
            1px solid var(--border);
    }

    .nav-inner {

        height:
            76px;

        display:
            flex;

        align-items:
            center;

        justify-content:
            space-between;
    }

    .logo {

        display:
            flex;

        align-items:
            center;

        gap:
            10px;

        color:
            var(--primary);

        font-size:
            21px;

        font-weight:
            800;
    }

    .logo-icon {

        width:
            42px;

        height:
            42px;

        border-radius:
            13px;

        display:
            flex;

        align-items:
            center;

        justify-content:
            center;

        color:
            white;

        background:
            linear-gradient(135deg,
                #2563eb,
                #1d4ed8);
    }

    .nav-links {

        display:
            flex;

        align-items:
            center;

        gap:
            27px;
    }

    .nav-links a {

        color:
            var(--muted);

        font-size:
            13px;

        font-weight:
            700;
    }

    .nav-links a:hover,
    .nav-links a.active {

        color:
            var(--primary);
    }

    .profile-mini {

        display:
            flex;

        align-items:
            center;

        gap:
            9px;

        padding:
            5px 12px 5px 5px;

        border:
            1px solid var(--border);

        border-radius:
            50px;

        background:
            var(--surface);
    }

    .avatar-small {

        width:
            38px;

        height:
            38px;

        border-radius:
            50%;

        display:
            flex;

        align-items:
            center;

        justify-content:
            center;

        background:
            var(--primary);

        color:
            white;

        font-weight:
            800;
    }

    .mini-name {

        font-size:
            12px;

        font-weight:
            700;

        max-width:
            120px;

        overflow:
            hidden;

        text-overflow:
            ellipsis;

        white-space:
            nowrap;
    }

    /*
    |--------------------------------------------------------------------------
    | PAGE
    |--------------------------------------------------------------------------
    */

    .page {

        padding:
            45px 0 70px;
    }

    .page-header {

        margin-bottom:
            28px;
    }

    .page-header h1 {

        font-size:
            30px;

        font-weight:
            800;
    }

    .page-header p {

        color:
            var(--muted);

        margin-top:
            6px;

        font-size:
            13px;
    }

    /*
    |--------------------------------------------------------------------------
    | PROFILE LAYOUT
    |--------------------------------------------------------------------------
    */

    .profile-layout {

        display:
            grid;

        grid-template-columns:
            330px 1fr;

        gap:
            24px;

        align-items:
            start;
    }

    /*
    |--------------------------------------------------------------------------
    | PROFILE CARD
    |--------------------------------------------------------------------------
    */

    .profile-card {

        background:
            var(--surface);

        border:
            1px solid var(--border);

        border-radius:
            var(--radius);

        padding:
            28px;

        box-shadow:
            var(--shadow);

        text-align:
            center;
    }

    .avatar-large {

        width:
            105px;

        height:
            105px;

        margin:
            0 auto 18px;

        border-radius:
            50%;

        display:
            flex;

        align-items:
            center;

        justify-content:
            center;

        background:
            linear-gradient(135deg,
                #2563eb,
                #60a5fa);

        color:
            white;

        font-size:
            38px;

        font-weight:
            800;

        box-shadow:
            0 12px 30px rgba(37, 99, 235, .25);
    }

    .avatar-large { position: relative; overflow: hidden; border: 5px solid #fff; outline: 1px solid #dbeafe; }
    .avatar-large img { width: 100%; height: 100%; display: block; object-fit: cover; border-radius: 50%; }
    .avatar-upload-form { display: grid; justify-items: center; gap: 7px; margin: -5px 0 18px; }
    .avatar-change-btn { display: inline-flex; align-items: center; gap: 8px; padding: 9px 14px; border: 1px solid #bfdbfe; border-radius: 999px; background: var(--surface-3); color: #1d4ed8; font-size: 11px; font-weight: 800; cursor: pointer; transition: .2s; }
    .avatar-change-btn:hover { background: #dbeafe; transform: translateY(-1px); }
    .avatar-upload-form p { color: #94a3b8; font-size: 10px; }
    .profile-card { position: relative; overflow: hidden; }
    .profile-card:before { content: ""; display: block; height: 5px; position: absolute; top: 0; left: 0; right: 0; background: linear-gradient(90deg,#2563eb,#38bdf8,#14b8a6); }
    .card { transition: transform .2s ease, box-shadow .2s ease; }
    .card:hover { box-shadow: 0 16px 38px rgba(15,23,42,.08); }

    .profile-card h2 {

        font-size:
            19px;

        font-weight:
            800;
    }

    .profile-email {

        color:
            var(--muted);

        font-size:
            12px;

        margin-top:
            5px;

        word-break:
            break-word;
    }

    .role-badge {

        display:
            inline-flex;

        align-items:
            center;

        gap:
            6px;

        margin-top:
            15px;

        padding:
            7px 13px;

        border-radius:
            50px;

        background:
            var(--surface-3);

        color:
            var(--primary);

        font-size:
            10px;

        font-weight:
            800;

        text-transform:
            uppercase;
    }

    .profile-info {

        border-top:
            1px solid var(--border);

        margin-top:
            25px;

        padding-top:
            20px;

        text-align:
            left;
    }

    .info-row {

        display:
            flex;

        justify-content:
            space-between;

        gap:
            15px;

        padding:
            11px 0;

        border-bottom:
            1px solid #f1f5f9;
    }

    .info-row:last-child {
        border-bottom: none;
    }

    .info-label {

        color:
            var(--muted);

        font-size:
            11px;
    }

    .info-value {

        font-size:
            11px;

        font-weight:
            700;

        text-align:
            right;
    }

    /*
    |--------------------------------------------------------------------------
    | RIGHT CONTENT
    |--------------------------------------------------------------------------
    */

    .content-column {

        display:
            grid;

        gap:
            22px;
    }

    .card {

        background:
            var(--surface);

        border:
            1px solid var(--border);

        border-radius:
            var(--radius);

        padding:
            25px;

        box-shadow:
            var(--shadow);
    }

    .card-header {

        display:
            flex;

        align-items:
            center;

        gap:
            12px;

        margin-bottom:
            22px;
    }

    .card-icon {

        width:
            42px;

        height:
            42px;

        border-radius:
            12px;

        background:
            var(--surface-3);

        color:
            var(--primary);

        display:
            flex;

        align-items:
            center;

        justify-content:
            center;
    }

    .card-header h2 {

        font-size:
            17px;

        font-weight:
            800;
    }

    .card-header p {

        color:
            var(--muted);

        font-size:
            11px;

        margin-top:
            2px;
    }

    /*
    |--------------------------------------------------------------------------
    | ALERT
    |--------------------------------------------------------------------------
    */

    .alert {

        padding:
            14px 17px;

        border-radius:
            12px;

        margin-bottom:
            20px;

        display:
            flex;

        align-items:
            center;

        gap:
            10px;

        font-size:
            12px;

        font-weight:
            700;
    }

    .alert-success {

        background:
            #dcfce7;

        color:
            #15803d;

        border:
            1px solid #bbf7d0;
    }

    .alert-error {

        background:
            #fee2e2;

        color:
            #b91c1c;

        border:
            1px solid #fecaca;
    }

    /*
    |--------------------------------------------------------------------------
    | FORM
    |--------------------------------------------------------------------------
    */

    .form-grid {

        display:
            grid;

        grid-template-columns:
            1fr 1fr;

        gap:
            18px;
    }

    .form-group {

        display:
            flex;

        flex-direction:
            column;

        gap:
            7px;
    }

    .form-group.full {
        grid-column:
            1 / -1;
    }

    .form-group label {

        font-size:
            11px;

        color:
            var(--muted);

        font-weight:
            800;
    }

    .input-wrapper {

        position:
            relative;
    }

    .input-wrapper i {

        position:
            absolute;

        left:
            14px;

        top:
            50%;

        transform:
            translateY(-50%);

        color:
            #94a3b8;

        font-size:
            13px;
    }

    .input-wrapper input {

        width:
            100%;

        height:
            48px;

        border:
            1px solid var(--border);

        border-radius:
            12px;

        padding:
            0 14px 0 40px;

        outline:
            none;

        background:
            var(--surface-2);

        color:
            var(--dark);

        font-size:
            12px;

        font-weight:
            600;

        transition:
            .2s;
    }

    .input-wrapper input:focus {

        background:
            var(--surface);

        border-color:
            var(--primary);

        box-shadow:
            0 0 0 3px rgba(37, 99, 235, .1);
    }

    .readonly {

        background:
            #f1f5f9 !important;

        color:
            #64748b !important;

        cursor:
            not-allowed;
    }

    .button-row {

        display:
            flex;

        justify-content:
            flex-end;

        margin-top:
            20px;
    }

    .btn {

        display:
            inline-flex;

        align-items:
            center;

        justify-content:
            center;

        gap:
            8px;

        border:
            none;

        cursor:
            pointer;

        padding:
            12px 20px;

        border-radius:
            11px;

        font-size:
            12px;

        font-weight:
            800;

        transition:
            .2s;
    }

    .btn-primary {

        color:
            white;

        background:
            var(--primary);

        box-shadow:
            0 8px 18px rgba(37, 99, 235, .2);
    }

    .btn-primary:hover {

        background:
            var(--primary-dark);

        transform:
            translateY(-1px);
    }

    /*
    |--------------------------------------------------------------------------
    | PASSWORD
    |--------------------------------------------------------------------------
    */

    .password-wrapper {
        position:
            relative;
    }

    .password-wrapper input {
        padding-right:
            45px;
    }

    .toggle-password {

        position:
            absolute;

        right:
            14px;

        top:
            50%;

        transform:
            translateY(-50%);

        border:
            none;

        background:
            none;

        color:
            #94a3b8;

        cursor:
            pointer;
    }

    .password-help {

        margin-top:
            15px;

        padding:
            12px 14px;

        border-radius:
            11px;

        background:
            var(--surface-3);

        color:
            #1d4ed8;

        font-size:
            10px;

        line-height:
            1.7;
    }

    /*
    |--------------------------------------------------------------------------
    | DANGER / LOGOUT
    |--------------------------------------------------------------------------
    */

    .account-actions {

        display:
            flex;

        justify-content:
            space-between;

        align-items:
            center;

        gap:
            15px;
    }

    .logout-btn {

        display:
            inline-flex;

        align-items:
            center;

        gap:
            8px;

        padding:
            11px 16px;

        border-radius:
            10px;

        background:
            #fee2e2;

        color:
            #b91c1c;

        font-size:
            11px;

        font-weight:
            800;
    }

    .logout-btn:hover {

        background:
            #fecaca;
    }

    .account-text h3 {

        font-size:
            13px;
    }

    .account-text p {

        color:
            var(--muted);

        font-size:
            10px;

        margin-top:
            3px;
    }

    /*
    |--------------------------------------------------------------------------
    | FOOTER
    |--------------------------------------------------------------------------
    */

    footer {

        background:
            #0f172a;

        color:
            white;

        padding:
            30px 0;

        margin-top:
            20px;
    }

    .footer-inner {

        display:
            flex;

        justify-content:
            space-between;

        align-items:
            center;

        gap:
            20px;
    }

    .footer-brand {

        font-weight:
            800;

        font-size:
            15px;
    }

    .footer-text {

        color:
            #94a3b8;

        font-size:
            10px;
    }

    /*
    |--------------------------------------------------------------------------
    | RESPONSIVE
    |--------------------------------------------------------------------------
    */

    @media (max-width: 900px) {

        .profile-layout {

            grid-template-columns:
                1fr;
        }

        .profile-card {

            max-width:
                500px;

            width:
                100%;

            margin:
                auto;
        }

    }

    @media (max-width: 700px) {

        .container {

            width:
                min(100% - 24px,
                    1180px);
        }

        .nav-inner {

            height:
                68px;
        }

        .nav-links {

            display:
                none;
        }

        .mini-name {

            display:
                none;
        }

        .page {

            padding:
                30px 0 50px;
        }

        .page-header h1 {

            font-size:
                25px;
        }

        .card {

            padding:
                20px;
        }

        .form-grid {

            grid-template-columns:
                1fr;
        }

        .form-group.full {

            grid-column:
                auto;
        }

        .button-row {

            justify-content:
                stretch;
        }

        .button-row .btn {

            width:
                100%;
        }

        .account-actions {

            align-items:
                flex-start;

            flex-direction:
                column;
        }

        .logout-btn {

            width:
                100%;

            justify-content:
                center;
        }

        .footer-inner {

            flex-direction:
                column;

            text-align:
                center;
        }

    }

    @media (max-width: 420px) {

        .profile-card {

            padding:
                22px 17px;
        }

        .card {

            padding:
                17px;
        }

        .avatar-large {

            width:
                90px;

            height:
                90px;

            font-size:
                32px;
        }

        .info-row {

            flex-direction:
                column;

            gap:
                3px;
        }

        .info-value {

            text-align:
                left;
        }

    }
    </style>

<link rel="stylesheet" href="../assets/css/user-modern.css">
<script src="../assets/js/user-modern.js" defer></script>

    <style>
    /* ===== Profile polish (theme aware) ===== */

    .page-header {
        margin-bottom: 26px;
    }

    .page-header h1 {
        letter-spacing: -1px;
    }

    .profile-layout {
        align-items: start;
    }

    .profile-card {
        position: sticky;
        top: 96px;
        overflow: hidden;
        padding: 0 0 26px;
        text-align: center;
        background: var(--surface);
        border: 1px solid var(--line);
        border-radius: 26px;
        box-shadow: var(--shadow);
    }

    .profile-card::before {
        content: "";
        display: block;
        height: 112px;
        margin-bottom: -58px;
        background:
            radial-gradient(circle at 20% 20%, rgba(255, 255, 255, .22), transparent 45%),
            linear-gradient(125deg, #2563eb, #1e3a8a);
    }

    .profile-card>* {
        position: relative;
    }

    .profile-card {
        display: flex;
        flex-direction: column;
        align-items: center;
    }

    .profile-card::before {
        width: 100%;
        flex: none;
    }

    .profile-info {
        width: calc(100% - 44px);
    }

    .activity-link {
        order: 99;
        width: calc(100% - 44px);
        margin: 14px 22px 0;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 9px;
        padding: 12px 14px;
        font-size: 13px;
        font-weight: 700;
        line-height: 1.35;
        text-align: center;
        color: var(--primary);
        text-decoration: none;
        background: var(--surface-3);
        border-radius: 14px;
        transition: .2s;
    }

    .activity-link:hover {
        color: #fff;
        background: var(--primary);
    }

    .avatar-large {
        width: 116px;
        height: 116px;
        margin: 0 auto 14px;
        border: 5px solid var(--surface) !important;
        outline: 0 !important;
        box-shadow: 0 10px 28px rgba(15, 23, 42, .22);
    }

    .avatar-upload-form {
        margin-bottom: 14px;
    }

    .avatar-change-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 9px 16px;
        font-size: 13px;
        font-weight: 700;
        color: var(--primary);
        cursor: pointer;
        background: var(--surface-3);
        border: 0;
        border-radius: 30px;
        transition: .2s;
    }

    .avatar-change-btn:hover {
        color: #fff;
        background: var(--primary);
    }

    .avatar-upload-form p {
        margin: 8px 0 0;
        font-size: 11.5px;
        color: var(--muted);
    }

    .profile-card h2 {
        margin: 6px 20px 2px;
        font-size: 21px;
        letter-spacing: -.5px;
        color: var(--ink);
    }

    .profile-email {
        margin: 0 20px;
        font-size: 13px;
        color: var(--muted);
        overflow-wrap: anywhere;
    }

    .role-badge {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        margin-top: 14px;
        padding: 7px 14px;
        font-size: 12px;
        font-weight: 800;
        text-transform: capitalize;
        color: var(--primary);
        background: var(--surface-3);
        border-radius: 30px;
    }

    .profile-info {
        margin: 22px 22px 0;
        padding: 6px 16px;
        text-align: left;
        background: var(--surface-2);
        border: 1px solid var(--line);
        border-radius: 16px;
    }

    .info-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 12px 0;
        border-bottom: 1px dashed var(--line);
    }

    .info-row:last-child {
        border-bottom: 0;
    }

    .info-label {
        font-size: 12.5px;
        color: var(--muted);
    }

    .info-value {
        font-size: 13px;
        font-weight: 700;
        color: var(--ink);
    }

    .content-column {
        display: grid;
        gap: 22px;
    }

    .content-column .card {
        padding: 26px;
        background: var(--surface);
        border: 1px solid var(--line);
        border-radius: 24px;
        box-shadow: var(--shadow);
    }

    .card-header {
        display: flex;
        align-items: center;
        gap: 14px;
        padding-bottom: 20px;
        margin-bottom: 22px;
        border-bottom: 1px solid var(--line);
    }

    .card-header h2 {
        margin: 0;
        font-size: 18px;
        letter-spacing: -.3px;
        color: var(--ink);
    }

    .card-header p {
        margin: 3px 0 0;
        font-size: 13px;
        color: var(--muted);
    }

    .card-icon {
        flex: 0 0 auto;
        width: 46px;
        height: 46px;
        display: grid;
        place-items: center;
        font-size: 18px;
        color: var(--primary);
        background: var(--surface-3);
        border-radius: 15px;
    }

    .form-group label {
        display: block;
        margin-bottom: 8px;
        font-size: 13px;
        font-weight: 700;
        color: var(--ink-2);
    }

    .input-wrapper {
        position: relative;
    }

    .content-column .input-wrapper>i:first-child {
        position: absolute;
        z-index: 1;
        left: 17px;
        top: 50%;
        transform: translateY(-50%);
        font-size: 14px;
        color: var(--muted);
        pointer-events: none;
    }

    .content-column .input-wrapper input {
        width: 100%;
        height: 52px;
        padding: 0 16px 0 46px;
        font-size: 14px;
        font-weight: 600;
        font: inherit;
        color: var(--ink);
        background: var(--surface-2);
        border: 1.5px solid var(--line);
        border-radius: 14px;
        outline: none;
        transition: .18s;
    }

    .content-column .input-wrapper input:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 4px rgba(37, 99, 235, .12);
    }

    .content-column .input-wrapper:focus-within>i:first-child {
        color: var(--primary);
    }

    .content-column .input-wrapper input[readonly],
    .content-column .input-wrapper input.readonly {
        color: var(--muted);
        background: var(--surface-3) !important;
        cursor: not-allowed;
    }

    .content-column .password-wrapper input {
        padding-right: 50px;
    }

    .alert {
        border-radius: 16px;
    }

    @media (max-width: 960px) {
        .profile-card {
            position: relative;
            top: 0;
        }
    }

    @media (max-width: 560px) {
        .content-column .card {
            padding: 20px;
            border-radius: 20px;
        }
    }
    </style>
</head>

<body>

    <?php
    require_once dirname(__DIR__) . "/includes/user-header.php";
    ?>


    <!-- =====================================================
     MAIN
===================================================== -->

    <main class="page">

        <div class="container">

            <div class="page-header">

                <h1>
                    My Profile
                </h1>

                <p>
                    Manage your personal information and account security.
                </p>

            </div>


            <!-- =================================================
             ALERTS
        ================================================== -->

            <?php if ($success !== ""): ?>

            <div class="alert alert-success">

                <i class="fa-solid fa-circle-check"></i>

                <?= e($success) ?>

            </div>

            <?php endif; ?>


            <?php if ($error !== ""): ?>

            <div class="alert alert-error">

                <i class="fa-solid fa-circle-exclamation"></i>

                <?= e($error) ?>

            </div>

            <?php endif; ?>


            <div class="profile-layout">


                <!-- =================================================
                 PROFILE SUMMARY
            ================================================== -->

                <aside class="profile-card"><a href="activity.php" class="activity-link"><i class="fa-regular fa-bell"></i> Notifications, saved hotels and payments <i class="fa-solid fa-arrow-right"></i></a>

                    <div class="avatar-large" id="profileAvatarPreview">
                        <?php if (!empty($dbUser['avatar_url']) && preg_match('~^avatars/[a-zA-Z0-9_.-]+$~', (string)$dbUser['avatar_url'])): ?>
                            <img src="../uploads/<?= e($dbUser['avatar_url']) ?>?v=<?= @filemtime(dirname(__DIR__) . '/uploads/' . $dbUser['avatar_url']) ?: time() ?>" alt="Profile photo">
                        <?php else: ?><?= e($initial) ?><?php endif; ?>
                    </div>
                    <form class="avatar-upload-form" method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="upload_avatar">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['profile_csrf']) ?>">
                        <input type="file" name="avatar" id="avatarInput" accept="image/jpeg,image/png,image/webp" hidden required>
                        <button type="button" class="avatar-change-btn" onclick="document.getElementById('avatarInput').click()">
                            <i class="fa-solid fa-camera"></i> Change photo
                        </button>
                        <p>JPG, PNG or WEBP · Up to 3 MB</p>
                    </form>


                    <h2>

                        <?= e($userName) ?>

                    </h2>


                    <div class="profile-email">

                        <?= e($userEmail) ?>

                    </div>


                    <div class="role-badge">

                        <i class="fa-solid fa-user-shield"></i>

                        <?= e($userRole) ?>

                    </div>


                    <div class="profile-info">

                        <div class="info-row">

                            <span class="info-label">
                                User ID
                            </span>

                            <span class="info-value">
                                #<?= (int)$dbUser["id"] ?>
                            </span>

                        </div>


                        <div class="info-row">

                            <span class="info-label">
                                Account Role
                            </span>

                            <span class="info-value">
                                <?= e(ucfirst($userRole)) ?>
                            </span>

                        </div>


                        <div class="info-row">

                            <span class="info-label">
                                Member Since
                            </span>

                            <span class="info-value">
                                <?= e($memberSince) ?>
                            </span>

                        </div>


                        <div class="info-row">

                            <span class="info-label">
                                Account Status
                            </span>

                            <span class="info-value" style="color:#16a34a;">
                                <i class="fa-solid fa-circle" style="font-size:7px;">
                                </i>
                                Active
                            </span>

                        </div>

                    </div>

                </aside>


                <!-- =================================================
                 CONTENT
            ================================================== -->

                <div class="content-column">


                    <!-- =================================================
                     EDIT PROFILE
                ================================================== -->

                    <section class="card">

                        <div class="card-header">

                            <div class="card-icon">

                                <i class="fa-solid fa-user-pen"></i>

                            </div>

                            <div>

                                <h2>
                                    Personal Information
                                </h2>

                                <p>
                                    Update your name and email address.
                                </p>

                            </div>

                        </div>


                        <form method="POST" autocomplete="off">

                            <input type="hidden" name="action" value="update_profile">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['profile_csrf']) ?>">


                            <div class="form-grid">


                                <div class="form-group">

                                    <label>
                                        Full Name
                                    </label>

                                    <div class="input-wrapper">

                                        <i class="fa-solid fa-user"></i>

                                        <input type="text" name="name" value="<?= e($userName) ?>" maxlength="100"
                                            required>

                                    </div>

                                </div>


                                <div class="form-group">

                                    <label>
                                        Email Address
                                    </label>

                                    <div class="input-wrapper">

                                        <i class="fa-solid fa-envelope"></i>

                                        <input type="email" name="email" value="<?= e($userEmail) ?>" maxlength="150"
                                            required>

                                    </div>

                                </div>


                                <div class="form-group">
                                    <label>Phone Number</label>
                                    <div class="input-wrapper">
                                        <i class="fa-solid fa-phone"></i>
                                        <input type="tel" name="phone" value="<?= e($userPhone) ?>" maxlength="30" placeholder="Enter your phone number">
                                    </div>
                                </div>

                                <div class="form-group">

                                    <label>
                                        Account Role
                                    </label>

                                    <div class="input-wrapper">

                                        <i class="fa-solid fa-user-shield"></i>

                                        <input type="text" value="<?= e(ucfirst($userRole)) ?>" class="readonly"
                                            readonly>

                                    </div>

                                </div>


                                <div class="form-group">

                                    <label>
                                        User ID
                                    </label>

                                    <div class="input-wrapper">

                                        <i class="fa-solid fa-hashtag"></i>

                                        <input type="text" value="#<?= (int)$dbUser["id"] ?>" class="readonly" readonly>

                                    </div>

                                </div>

                            </div>


                            <div class="button-row">

                                <button type="submit" class="btn btn-primary">

                                    <i class="fa-solid fa-floppy-disk"></i>

                                    Save Changes

                                </button>

                            </div>

                        </form>

                    </section>


                    <!-- =================================================
                     CHANGE PASSWORD
                ================================================== -->

                    <section class="card">

                        <div class="card-header">

                            <div class="card-icon">

                                <i class="fa-solid fa-lock"></i>

                            </div>

                            <div>

                                <h2>
                                    Change Password
                                </h2>

                                <p>
                                    Keep your account secure with a strong password.
                                </p>

                            </div>

                        </div>


                        <form method="POST" autocomplete="off" id="passwordForm">

                            <input type="hidden" name="action" value="change_password">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['profile_csrf']) ?>">


                            <div class="form-grid">


                                <!-- CURRENT PASSWORD -->

                                <div class="form-group full">

                                    <label>
                                        Current Password
                                    </label>

                                    <div class="input-wrapper password-wrapper">

                                        <i class="fa-solid fa-key"></i>

                                        <input type="password" name="current_password" id="current_password" required>

                                        <button type="button" class="toggle-password"
                                            onclick="togglePassword('current_password', this)">

                                            <i class="fa-solid fa-eye"></i>

                                        </button>

                                    </div>

                                </div>


                                <!-- NEW PASSWORD -->

                                <div class="form-group">

                                    <label>
                                        New Password
                                    </label>

                                    <div class="input-wrapper password-wrapper">

                                        <i class="fa-solid fa-lock"></i>

                                        <input type="password" name="new_password" id="new_password" minlength="6"
                                            required>

                                        <button type="button" class="toggle-password"
                                            onclick="togglePassword('new_password', this)">

                                            <i class="fa-solid fa-eye"></i>

                                        </button>

                                    </div>

                                </div>


                                <!-- CONFIRM PASSWORD -->

                                <div class="form-group">

                                    <label>
                                        Confirm New Password
                                    </label>

                                    <div class="input-wrapper password-wrapper">

                                        <i class="fa-solid fa-shield-halved"></i>

                                        <input type="password" name="confirm_password" id="confirm_password"
                                            minlength="6" required>

                                        <button type="button" class="toggle-password"
                                            onclick="togglePassword('confirm_password', this)">

                                            <i class="fa-solid fa-eye"></i>

                                        </button>

                                    </div>

                                </div>

                            </div>


                            <div class="password-help">

                                <i class="fa-solid fa-circle-info"></i>

                                Password must contain at least
                                <strong>6 characters</strong>.
                                For better security, use a combination
                                of letters, numbers and symbols.

                            </div>


                            <div class="button-row">

                                <button type="submit" class="btn btn-primary">

                                    <i class="fa-solid fa-key"></i>

                                    Change Password

                                </button>

                            </div>

                        </form>

                    </section>


                    <!-- =================================================
                     ACCOUNT
                ================================================== -->

                    <section class="card">

                        <div class="account-actions">

                            <div class="account-text">

                                <h3>
                                    Sign out of your account
                                </h3>

                                <p>
                                    You will need to login again to access your account.
                                </p>

                            </div>


                            <a href="../auth/logout.php" class="logout-btn"
                                onclick="return confirm('Are you sure you want to logout?')">

                                <i class="fa-solid fa-right-from-bracket"></i>

                                Logout

                            </a>

                        </div>

                    </section>

                </div>

            </div>

        </div>

    </main>


    <!-- =====================================================
     FOOTER
===================================================== -->

    <footer>

        <div class="container footer-inner">

            <div>

                <div class="footer-brand">
                    We Booking
                </div>

                <div class="footer-text">
                    Explore More. Worry Less.
                </div>

            </div>

            <div class="footer-text">

                © <?= date("Y") ?>
                We Booking. All rights reserved.

            </div>

        </div>

    </footer>


    <script>
    /*
|--------------------------------------------------------------------------
| TOGGLE PASSWORD
|--------------------------------------------------------------------------
*/

    const avatarInput = document.getElementById('avatarInput');
    if (avatarInput) {
        avatarInput.addEventListener('change', function () {
            const file = this.files && this.files[0];
            if (!file) return;
            if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 3 * 1024 * 1024) {
                alert('Choose a JPG, PNG or WEBP image under 3 MB.');
                this.value = '';
                return;
            }
            const preview = document.getElementById('profileAvatarPreview');
            const reader = new FileReader();
            reader.onload = event => {
                preview.innerHTML = '<img alt="Profile photo preview">';
                preview.querySelector('img').src = event.target.result;
            };
            reader.readAsDataURL(file);
            this.form.submit();
        });
    }

    function togglePassword(
        inputId,
        button
    ) {

        const input =
            document.getElementById(inputId);

        const icon =
            button.querySelector("i");

        if (input.type === "password") {

            input.type = "text";

            icon.classList.remove(
                "fa-eye"
            );

            icon.classList.add(
                "fa-eye-slash"
            );

        } else {

            input.type = "password";

            icon.classList.remove(
                "fa-eye-slash"
            );

            icon.classList.add(
                "fa-eye"
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | PASSWORD CONFIRMATION
    |--------------------------------------------------------------------------
    */

    document
        .getElementById("passwordForm")
        .addEventListener(
            "submit",
            function(event) {

                const newPassword =
                    document.getElementById(
                        "new_password"
                    ).value;

                const confirmPassword =
                    document.getElementById(
                        "confirm_password"
                    ).value;

                if (
                    newPassword !==
                    confirmPassword
                ) {

                    event.preventDefault();

                    alert(
                        "New password and confirmation password do not match."
                    );

                }

            }
        );
    </script>

</body>

</html>
