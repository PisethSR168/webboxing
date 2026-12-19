<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$routes = [
    'admin'   => 'admin/dashboard.php',
    'manager' => 'manager/dashboard.php',
    'staff'   => 'staff/dashboard.php',
    'user'    => 'user/dashboard.php',
];

if (!empty($_SESSION['user']) && is_array($_SESSION['user'])) {
    $role = strtolower(trim((string)($_SESSION['user']['role'] ?? '')));
    $role = match ($role) {
        'administrator' => 'admin',
        'customer', 'guest', 'client' => 'user',
        default => $role,
    };

    if (isset($routes[$role])) {
        header('Location: ' . $routes[$role]);
        exit;
    }
}

header('Location: auth/index.php');
exit;
