<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function requireLogin()
{
    if (!isset($_SESSION["user"])) {

        header("Location: ../auth/login.php");
        exit;
    }
    global $pdo;
    if (isset($pdo)) {
        try { $_SESSION['user'] = wbActor($pdo, (int)$_SESSION['user']['id']); }
        catch (Throwable $error) { unset($_SESSION['user']); header('Location: ../auth/login.php'); exit; }
    }

}

function canonicalUserRole(mixed $role): string
{
    $role = strtolower(trim((string)$role));

    return match ($role) {
        'customer', 'guest', 'client' => 'user',
        'administrator' => 'admin',
        default => $role,
    };
}

/* Staff/manager/admin pages include this file. Load live refresh once per
 * HTML response so concurrent payment and reservation changes appear automatically. */
if (!defined('WB_LIVE_REFRESH_HOOKED')) {
    define('WB_LIVE_REFRESH_HOOKED', true);
    register_shutdown_function(static function (): void {
        if (PHP_SAPI === 'cli' || http_response_code() >= 300) {
            return;
        }
        foreach (headers_list() as $header) {
            if (stripos($header, 'Location:') === 0) {
                return;
            }
            if (stripos($header, 'Content-Type:') === 0 && stripos($header, 'text/html') === false) {
                return;
            }
        }
        echo '<script src="../assets/js/live-refresh.js"></script>';
    });
}

function requireRoles(array $roles): void
{
    requireLogin();
    $role = canonicalUserRole($_SESSION['user']['role'] ?? '');
    $_SESSION['user']['role'] = $role;
    $allowed = array_map(
        static fn ($value) => canonicalUserRole($value),
        $roles
    );

    if (!in_array($role, $allowed, true)) {
        http_response_code(403);
        exit('Access denied.');
    }
}

function requireRole($role)
{
    requireRoles([(string)$role]);
}

function redirectByRole()
{
    $role = canonicalUserRole($_SESSION["user"]["role"] ?? '');
    $_SESSION['user']['role'] = $role;

    switch ($role) {

        case "admin":
            header("Location: ../admin/dashboard.php");
            break;

        case "manager":
            header("Location: ../manager/dashboard.php");
            break;

        case "staff":
            header("Location: ../staff/dashboard.php");
            break;

        case "user":
            header("Location: ../user/dashboard.php");
            break;

        default:
            session_destroy();
            header("Location: ../auth/login.php");
            break;
    }

    exit;
}
