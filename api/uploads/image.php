<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('Only POST is allowed', 405);
$user = requireRole(['admin', 'manager']);
try {
    $kind = (string)($_POST['kind'] ?? '');
    wbAssert(in_array($kind, ['hotels', 'rooms'], true), 'Invalid image category', 422);
    wbAssert($kind !== 'hotels' || strtolower((string)$user->role) === 'admin', 'Only admin can upload hotel images', 403);
    wbAssert(strtolower((string)$user->role) === 'admin' || (int)($user->hotel_id ?? 0) > 0, 'Hotel assignment is required', 403);
    $file = $_FILES['image'] ?? null;
    wbAssert(is_array($file) && (int)$file['error'] === UPLOAD_ERR_OK && (int)$file['size'] > 0 && (int)$file['size'] <= 3 * 1024 * 1024, 'Choose an image under 3 MB', 422);
    wbAssert(is_uploaded_file($file['tmp_name']), 'Invalid image upload', 422);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    wbAssert($extension !== null, 'Use JPG, PNG or WEBP', 422);
    $info = @getimagesize($file['tmp_name']);
    wbAssert(is_array($info) && $info[0] > 0 && $info[1] > 0 && $info[0] <= 6000 && $info[1] <= 6000, 'Invalid image dimensions', 422);
    $directory = dirname(__DIR__, 2) . '/HotelReservationSystem/uploads/' . $kind;
    wbAssert(is_dir($directory) || mkdir($directory, 0755, true), 'Could not create image folder', 500);
    $name = 'image_' . bin2hex(random_bytes(16)) . '.' . $extension;
    wbAssert(move_uploaded_file($file['tmp_name'], $directory . '/' . $name), 'Could not save image. Check upload folder permissions.', 500);
    ok(['path' => $kind . '/' . $name], 'Image uploaded');
} catch (Throwable $error) { dbError($error); }
