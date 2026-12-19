<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) session_start();
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/panel_shell.php';
requireRole('manager');

$manager = $_SESSION['user'];
$managerId = (int)($manager['id'] ?? 0);
$managerHotelId = (int)($manager['hotel_id'] ?? 0);
if ($managerHotelId <= 0) {
    $q = $pdo->prepare('SELECT hotel_id FROM users WHERE id = ? LIMIT 1');
    $q->execute([$managerId]);
    $managerHotelId = (int)$q->fetchColumn();
    $_SESSION['user']['hotel_id'] = $managerHotelId;
}
if ($managerHotelId <= 0) {
    http_response_code(403);
    exit('No hotel has been assigned to this manager account. Ask the administrator to assign a hotel.');
}

function me(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function managerCsrf(): string { if (empty($_SESSION['manager_csrf'])) $_SESSION['manager_csrf'] = bin2hex(random_bytes(32)); return $_SESSION['manager_csrf']; }
function managerVerifyCsrf(): void { if (!hash_equals($_SESSION['manager_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) { http_response_code(419); exit('Invalid form request. Please go back and try again.'); } }
function managerHotel(PDO $pdo, int $id): array { $s=$pdo->prepare('SELECT * FROM hotels WHERE id=? LIMIT 1'); $s->execute([$id]); return $s->fetch() ?: []; }
function managerUploadRoomImage(array $file, ?string $old = null): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [true, $old, ''];
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) return [false, $old, 'Image upload failed.'];
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) return [false, $old, 'Image must be 5MB or smaller.'];
    $finfo = new finfo(FILEINFO_MIME_TYPE); $mime = $finfo->file($file['tmp_name']);
    $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if (!isset($allowed[$mime])) return [false, $old, 'Use JPG, PNG, or WEBP only.'];
    $dir = dirname(__DIR__) . '/uploads/rooms'; if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = 'room_' . bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) return [false, $old, 'Could not save image. Check uploads/rooms permissions.'];
    if ($old && preg_match('/^[a-zA-Z0-9_.-]+$/', $old) && is_file($dir.'/'.$old)) @unlink($dir.'/'.$old);
    return [true, $name, ''];
}
function managerImage(?string $image): string { return $image ? '../uploads/rooms/'.rawurlencode(basename($image)) : 'https://images.unsplash.com/photo-1618773928121-c32242e63f39?auto=format&fit=crop&w=900&q=80'; }
function managerHotelLogoUrl(array $hotel): string { $i = (string)($hotel['image'] ?? ''); if ($i === '') return ''; if (preg_match('~^https?://~i', $i)) return $i; return '../uploads/hotels/' . rawurlencode(basename($i)); }
function managerAvatarUrl(?string $avatar): string { $a = trim((string)$avatar); if ($a === '') return ''; if (preg_match('~^https?://~i', $a)) return $a; return '../uploads/avatars/' . rawurlencode(basename($a)); }
function managerAvatarHtml(?string $avatar, string $name, int $size = 36): string {
    $url = managerAvatarUrl($avatar); $px = (int)$size;
    if ($url !== '') return '<img src="' . me($url) . '" alt="Profile" style="width:' . $px . 'px;height:' . $px . 'px;border-radius:50%;object-fit:cover;border:2px solid #e7ebf3;flex:none">';
    return '<span style="width:' . $px . 'px;height:' . $px . 'px;border-radius:50%;background:#6366f1;color:#fff;display:inline-grid;place-items:center;font-weight:800;font-size:' . (int)round($px * .42) . 'px;flex:none">' . me(mb_strtoupper(mb_substr(trim($name) ?: 'M', 0, 1))) . '</span>';
}
function managerMenu(): array
{
    return [
        'Overview' => ['dashboard.php' => ['fa-chart-pie', 'Dashboard']],
        'Operations' => [
            'reservations.php' => ['fa-calendar-check', 'Reservations'],
            'booking_create.php' => ['fa-calendar-plus', 'New booking'],
            'rooms.php' => ['fa-bed', 'Rooms'],
            'payments.php' => ['fa-credit-card', 'Payments'],
            'guests.php' => ['fa-users', 'Guests'],
        ],
        'Management' => [
            'staff.php' => ['fa-user-gear', 'Staff'],
            'reports.php' => ['fa-chart-line', 'Reports'],
            'hotel_edit.php' => ['fa-hotel', 'Hotel info'],
            'hotel_logo.php' => ['fa-image', 'Hotel logo'],
        ],
        'Account' => ['profile.php' => ['fa-user-pen', 'My profile']],
    ];
}
function managerLayoutStart(string $title): void
{
    global $manager, $managerHotelId, $pdo;
    wbPanelStart([
        'title' => $title,
        'subtitle' => 'Manage your hotel safely and efficiently.',
        'role_label' => 'Manager',
        'hotel' => managerHotel($pdo, $managerHotelId),
        'user' => $manager,
        'menu' => managerMenu(),
        'profile_url' => 'profile.php',
    ]);
}
function managerLayoutEnd(): void { wbPanelEnd(); }
