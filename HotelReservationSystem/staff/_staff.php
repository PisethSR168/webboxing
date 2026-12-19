<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/panel_shell.php';

requireRole('staff');

$staff = $_SESSION['user'];
$staffHotelId = (int)($staff['hotel_id'] ?? 0);

if ($staffHotelId <= 0) {
    $q = $pdo->prepare('SELECT hotel_id FROM users WHERE id=?');
    $q->execute([(int)$staff['id']]);
    $staffHotelId = (int)$q->fetchColumn();
    $_SESSION['user']['hotel_id'] = $staffHotelId;
}

if ($staffHotelId <= 0) {
    http_response_code(403);
    exit('No hotel has been assigned to this staff account.');
}

function se(mixed $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function staffCsrf(): string
{
    if (empty($_SESSION['staff_csrf'])) {
        $_SESSION['staff_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['staff_csrf'];
}

function staffVerify(): void
{
    if (
        !hash_equals(
            $_SESSION['staff_csrf'] ?? '',
            (string)($_POST['csrf'] ?? '')
        )
    ) {
        exit('Invalid request.');
    }
}

function staffStart(string $title): void
{
    global $staff, $staffHotelId, $pdo;
    $h = $pdo->prepare('SELECT * FROM hotels WHERE id=? LIMIT 1');
    $h->execute([$staffHotelId]);
    wbPanelStart([
        'title' => $title,
        'subtitle' => 'Front-desk operations for your hotel.',
        'role_label' => 'Staff',
        'hotel' => $h->fetch() ?: [],
        'user' => $staff,
        'menu' => [
            'Overview' => ['dashboard.php' => ['fa-chart-pie', 'Dashboard']],
            'Front desk' => [
                'reservations.php' => ['fa-calendar-check', 'Bookings'],
                'booking_create.php' => ['fa-calendar-plus', 'New booking'],
                'checkin.php' => ['fa-right-to-bracket', 'Check-in'],
                'checkout.php' => ['fa-right-from-bracket', 'Check-out'],
                'rooms.php' => ['fa-bed', 'Rooms'],
                'payments.php' => ['fa-credit-card', 'Payments'],
            ],
            'Reports' => ['reports.php' => ['fa-file-arrow-down', 'Reports']],
            'Account' => ['profile.php' => ['fa-user-pen', 'My profile']],
        ],
        'profile_url' => 'profile.php',
    ]);
}

function staffEnd(): void
{
    wbPanelEnd();
}
