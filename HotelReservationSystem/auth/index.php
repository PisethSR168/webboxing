<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once dirname(__DIR__) . '/config/database.php';

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/*
|--------------------------------------------------------------------------
| ROLE ROUTES
|--------------------------------------------------------------------------
*/
$routes = [
    'admin'   => '../admin/dashboard.php',
    'manager' => '../manager/dashboard.php',
    'staff'   => '../staff/dashboard.php',
    'user'    => '../user/dashboard.php',
];

$error = '';
$success = '';

/*
|--------------------------------------------------------------------------
| NORMALIZE ROLE
|--------------------------------------------------------------------------
*/
function normalizeRole(string $role): string
{
    $role = strtolower(trim($role));

    return match ($role) {
        'administrator' => 'admin',
        'customer', 'guest', 'client' => 'user',
        default => $role,
    };
}

/*
|--------------------------------------------------------------------------
| REDIRECT LOGGED-IN USER
|--------------------------------------------------------------------------
*/
if (!empty($_SESSION['user']) && is_array($_SESSION['user'])) {

    $currentRole = normalizeRole(
        (string)($_SESSION['user']['role'] ?? '')
    );

    if (isset($routes[$currentRole])) {
        header('Location: ' . $routes[$currentRole]);
        exit;
    }

    // Invalid role: clear invalid session
    unset($_SESSION['user']);
}

/*
|--------------------------------------------------------------------------
| CSRF TOKEN
|--------------------------------------------------------------------------
*/
if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| SUCCESS MESSAGE
|--------------------------------------------------------------------------
*/
if (isset($_GET['registered'])) {
    $success = 'Your account has been created. Please sign in.';
}

/*
|--------------------------------------------------------------------------
| LOGIN PROCESS
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $csrf = (string)($_POST['csrf_token'] ?? '');

    if (
        !isset($_SESSION['login_csrf']) ||
        !hash_equals($_SESSION['login_csrf'], $csrf)
    ) {
        $error = 'Invalid request. Please refresh the page.';

    } elseif ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';

    } else {

        try {

            $stmt = $pdo->prepare("
                SELECT
                    id,
                    name,
                    email,
                    password,
                    role,
                    hotel_id,
                    status
                FROM users
                WHERE email = ?
                LIMIT 1
            ");

            $stmt->execute([$email]);

            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                $error = 'Invalid email or password.';

            } elseif (
                strtolower(trim((string)($user['status'] ?? 'active')))
                !== 'active'
            ) {
                $error = 'Your account is inactive. Please contact administrator.';

            } elseif (!password_verify($password, (string)$user['password'])) {
                $error = 'Invalid email or password.';

            } else {

                /*
                |--------------------------------------------------------------------------
                | DETERMINE ROLE
                |--------------------------------------------------------------------------
                */
                $role = normalizeRole((string)$user['role']);

                /*
                |--------------------------------------------------------------------------
                | CHECK SUPPORTED ROLE
                |--------------------------------------------------------------------------
                */
                if (!isset($routes[$role])) {

                    $error = 'Your account role is not supported.';

                } else {

                    /*
                    |--------------------------------------------------------------------------
                    | REGENERATE SESSION
                    |--------------------------------------------------------------------------
                    */
                    session_regenerate_id(true);

                    unset($user['password']);

                    $user['role'] = $role;

                    $_SESSION['user'] = $user;

                    $_SESSION['login_csrf'] =
                        bin2hex(random_bytes(32));

                    /*
                    |--------------------------------------------------------------------------
                    | REDIRECT BASED ON ROLE
                    |--------------------------------------------------------------------------
                    */
                    header('Location: ' . $routes[$role]);
                    exit;
                }
            }

        } catch (PDOException $ex) {

            error_log('Login database error: ' . $ex->getMessage());

            $error = 'Unable to sign in. Please try again later.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#1253AD">

    <title>Sign In | We Booking</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <link rel="stylesheet" href="../assets/css/login.css">
</head>

<body>

    <div class="auth-shell">

        <section class="auth-visual">

            <div class="visual-logo">
                <img src="../assets/images/Logo-app.png" alt="We Booking">
                <span>We Booking</span>
            </div>

            <div class="visual-art">
                <img src="../assets/images/we-booking-banner.png" alt="We Booking hotel reservation illustration">
            </div>

            <div class="visual-copy">

                <span class="eyebrow">WELCOME TO WE BOOKING</span>

                <h1>
                    Your Stay,<br>
                    <span>Our Priority.</span>
                </h1>

                <p>
                    Discover comfortable stays, manage reservations,
                    and enjoy a smarter hotel booking experience.
                </p>

            </div>

            <div class="visual-footer">
                <span>YOUR PERFECT STAY STARTS HERE</span>
                <span>© <?= date('Y') ?> We Booking</span>
            </div>

        </section>


        <section class="auth-panel">

            <div class="auth-form-container">

                <div class="mobile-logo">
                    <img src="../assets/images/Logo-app.png" alt="We Booking">
                    <span>We Booking</span>
                </div>

                <div class="form-heading">

                    <div class="form-brand">
                        <img src="../assets/images/Logo-app.png" alt="">
                        <span>We Booking</span>
                    </div>

                    <h2>Welcome Back!</h2>

                    <p>Sign in to continue to your account.</p>

                </div>


                <?php if ($success !== ''): ?>
                <div class="alert success-alert">
                    <?= e($success) ?>
                </div>
                <?php endif; ?>


                <?php if ($error !== ''): ?>
                <div class="alert error-alert" role="alert">
                    <?= e($error) ?>
                </div>
                <?php endif; ?>


                <form method="POST" action="" autocomplete="on">

                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['login_csrf']) ?>">

                    <div class="field">

                        <label for="email">Email Address</label>

                        <div class="input-box">

                            <span class="field-symbol">✉</span>

                            <input type="email" name="email" id="email" placeholder="Enter your email address"
                                value="<?= e($_POST['email'] ?? '') ?>" autocomplete="username" required>

                        </div>

                    </div>


                    <div class="field">

                        <div class="field-heading">

                            <label for="password">Password</label>

                            <a href="forgot-password.php">
                                Forgot password?
                            </a>

                        </div>

                        <div class="input-box">

                            <span class="field-symbol">⌑</span>

                            <input type="password" name="password" id="password" placeholder="Enter your password"
                                autocomplete="current-password" required>

                            <button type="button" class="password-toggle" id="togglePassword"
                                aria-label="Show password">◉</button>

                        </div>

                    </div>


                    <label class="remember-row">

                        <input type="checkbox" name="remember" value="1">

                        <span class="checkmark"></span>

                        <span>Remember me</span>

                    </label>


                    <button type="submit" class="primary-button">

                        <span>Sign In</span>

                        <span class="button-arrow">→</span>

                    </button>

                </form>


                <div class="form-switch">

                    Don't have an account?

                    <a href="register.php">
                        Create an account
                    </a>

                </div>


                <div class="auth-security">
                    <span>✦</span>
                    Secure access to We Booking
                </div>


                <div class="auth-copyright">
                    © <?= date('Y') ?> We Booking. All rights reserved.
                </div>

            </div>

        </section>

    </div>


    <script>
    document.addEventListener('DOMContentLoaded', () => {

        const password = document.getElementById('password');
        const toggle = document.getElementById('togglePassword');

        if (password && toggle) {

            toggle.addEventListener('click', () => {

                const hidden = password.type === 'password';

                password.type = hidden ? 'text' : 'password';

                toggle.setAttribute(
                    'aria-label',
                    hidden ? 'Hide password' : 'Show password'
                );

                toggle.classList.toggle('active', hidden);

            });

        }

    });
    </script>

</body>

</html>