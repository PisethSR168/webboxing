<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once dirname(__DIR__) . '/config/database.php';

function re(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$error = '';

$name = trim((string)($_POST['name'] ?? ''));
$email = strtolower(trim((string)($_POST['email'] ?? '')));
$phone = trim((string)($_POST['phone'] ?? ''));

if (!empty($_SESSION['user'])) {
    $role = $_SESSION['user']['role'] ?? 'user';

    $routes = [
        'admin'   => '../admin/dashboard.php',
        'manager' => '../manager/dashboard.php',
        'staff'   => '../staff/dashboard.php',
        'user'    => '../user/dashboard.php',
    ];

    if (isset($routes[$role])) {
        header('Location: ' . $routes[$role]);
        exit;
    }
}

if (empty($_SESSION['register_csrf'])) {
    $_SESSION['register_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    $csrf = (string)($_POST['csrf_token'] ?? '');
    $terms = isset($_POST['terms']);

    if (!hash_equals($_SESSION['register_csrf'], $csrf)) {
        $error = 'Invalid request. Please refresh the page and try again.';

    } elseif (
        mb_strlen($name) < 2 ||
        mb_strlen($name) > 100 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL)
    ) {
        $error = 'Please enter your name and a valid email address.';

    } elseif (strlen($password) < 8) {
        $error = 'Password must contain at least 8 characters.';

    } elseif ($password !== $confirm) {
        $error = 'Password confirmation does not match.';

    } elseif (strlen($phone) > 30) {
        $error = 'Phone number is too long.';

    } elseif (!$terms) {
        $error = 'Please accept the Terms and Conditions.';

    } else {

        try {
            $exists = $pdo->prepare(
                'SELECT id FROM users WHERE email = ? LIMIT 1'
            );

            $exists->execute([$email]);

            if ($exists->fetch(PDO::FETCH_ASSOC)) {
                $error = 'This email address is already registered.';

            } else {

                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $create = $pdo->prepare(
                    "INSERT INTO users
                    (name, email, phone, password, role, status, created_at)
                    VALUES (?, ?, ?, ?, 'user', 'active', CURRENT_TIMESTAMP)"
                );

                $create->execute([
                    $name,
                    $email,
                    $phone !== '' ? $phone : null,
                    $hashedPassword
                ]);

                $userId = (int)$pdo->lastInsertId();

                session_regenerate_id(true);

                $_SESSION['user'] = [
                    'id'       => $userId,
                    'name'     => $name,
                    'email'    => $email,
                    'phone'    => $phone,
                    'role'     => 'user',
                    'hotel_id' => null,
                    'status'   => 'active',
                ];

                unset($_SESSION['register_csrf']);

                header('Location: ../user/dashboard.php');
                exit;
            }

        } catch (PDOException $exception) {

            error_log('We Booking registration error: ' . $exception->getMessage());

            if ($exception->getCode() === '23000') {
                $error = 'This email address is already registered.';
            } else {
                $error = 'Unable to create your account. Please try again.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="theme-color" content="#c9c8d8">
    <meta name="description" content="Create your We Booking account.">

    <title>Create Account | We Booking</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <link rel="stylesheet" href="../assets/css/login.css">
</head>

<body>

    <div class="auth-shell">

        <!-- LEFT VISUAL SECTION -->

        <section class="auth-visual">

            <div class="visual-logo">
                <img src="../assets/images/Logo-app.png" alt="We Booking">
                <span>We Booking</span>
            </div>

            <div class="visual-art">
                <img src="../assets/images/we-booking-banner.png" alt="We Booking Hotel Reservation">
            </div>

            <div class="visual-copy">

                <span class="eyebrow">START YOUR JOURNEY</span>

                <h1>
                    Find Your Stay,<br>
                    <span>Feel at Home.</span>
                </h1>

                <p>
                    Join We Booking and discover a smarter way
                    to search hotels, reserve rooms, and
                    manage your perfect trips.
                </p>

            </div>

            <div class="visual-footer">
                <span>YOUR PERFECT STAY STARTS HERE</span>
                <span>© <?= date('Y') ?> We Booking</span>
            </div>

        </section>


        <!-- RIGHT REGISTER SECTION -->

        <section class="auth-panel">

            <div class="auth-form-container">

                <!-- MOBILE LOGO -->

                <div class="mobile-logo">
                    <img src="../assets/images/Logo-app.png" alt="We Booking">
                    <span>We Booking</span>
                </div>


                <!-- FORM HEADING -->

                <div class="form-heading">

                    <div class="form-brand">
                        <img src="../assets/images/Logo-app.png" alt="">
                        <span>We Booking</span>
                    </div>

                    <h2>Create Account</h2>

                    <p>Sign up to start your journey with us.</p>

                </div>


                <!-- ERROR MESSAGE -->

                <?php if ($error !== ''): ?>

                <div class="alert error-alert" role="alert">
                    <?= re($error) ?>
                </div>

                <?php endif; ?>


                <!-- REGISTER FORM -->

                <form method="POST" action="" autocomplete="on">

                    <input type="hidden" name="csrf_token" value="<?= re($_SESSION['register_csrf']) ?>">


                    <!-- FULL NAME -->

                    <div class="field">

                        <label for="name">Full Name</label>

                        <div class="input-box">

                            <span class="field-symbol">♙</span>

                            <input type="text" name="name" id="name" placeholder="Enter your full name"
                                value="<?= re($name) ?>" autocomplete="name" maxlength="100" required>

                        </div>

                    </div>


                    <!-- EMAIL -->

                    <div class="field">

                        <label for="email">Email Address</label>

                        <div class="input-box">

                            <span class="field-symbol">✉</span>

                            <input type="email" name="email" id="email" placeholder="Enter your email address"
                                value="<?= re($email) ?>" autocomplete="email" required>

                        </div>

                    </div>


                    <!-- PHONE -->

                    <div class="field">

                        <label for="phone">Phone Number <span class="optional">(Optional)</span></label>

                        <div class="input-box">

                            <span class="field-symbol">☎</span>

                            <input type="tel" name="phone" id="phone" placeholder="Enter your phone number"
                                value="<?= re($phone) ?>" maxlength="30" autocomplete="tel">

                        </div>

                    </div>


                    <!-- PASSWORD -->

                    <div class="field">

                        <label for="password">Password</label>

                        <div class="input-box">

                            <span class="field-symbol">⌑</span>

                            <input type="password" name="password" id="password" placeholder="Minimum 8 characters"
                                minlength="8" autocomplete="new-password" required>

                            <button type="button" class="password-toggle" data-target="password"
                                aria-label="Show password">◉</button>

                        </div>

                    </div>


                    <!-- CONFIRM PASSWORD -->

                    <div class="field">

                        <label for="confirm_password">Confirm Password</label>

                        <div class="input-box">

                            <span class="field-symbol">⌑</span>

                            <input type="password" name="confirm_password" id="confirm_password"
                                placeholder="Confirm your password" minlength="8" autocomplete="new-password" required>

                            <button type="button" class="password-toggle" data-target="confirm_password"
                                aria-label="Show password">◉</button>

                        </div>

                    </div>


                    <!-- TERMS -->

                    <label class="remember-row terms-row">

                        <input type="checkbox" name="terms" value="1" <?= isset($_POST['terms']) ? 'checked' : '' ?>>

                        <span class="checkmark"></span>

                        <span>
                            I agree to the
                            <a href="../terms.php">Terms and Conditions</a>
                        </span>

                    </label>


                    <!-- CREATE ACCOUNT BUTTON -->

                    <button type="submit" class="primary-button">

                        <span>Create Free Account</span>

                        <span class="button-arrow">→</span>

                    </button>

                </form>


                <!-- LOGIN LINK -->

                <div class="form-switch">

                    Already have an account?

                    <a href="index.php">Sign In</a>

                </div>


                <!-- SECURITY -->

                <div class="auth-security">
                    <span>✦</span>
                    Your information is protected
                </div>


                <!-- COPYRIGHT -->

                <div class="auth-copyright">
                    © <?= date('Y') ?> We Booking. All rights reserved.
                </div>

            </div>

        </section>

    </div>


    <!-- PASSWORD TOGGLE -->

    <script>
    document.addEventListener('DOMContentLoaded', function() {

        document.querySelectorAll('.password-toggle').forEach(function(button) {

            button.addEventListener('click', function() {

                const input = document.getElementById(
                    button.dataset.target
                );

                const isHidden = input.type === 'password';

                input.type = isHidden ? 'text' : 'password';

                button.setAttribute(
                    'aria-label',
                    isHidden ? 'Hide password' : 'Show password'
                );

                button.classList.toggle('active', isHidden);

            });

        });

    });
    </script>

</body>

</html>