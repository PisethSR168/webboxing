<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('Only POST is allowed', 405);
$user = authUser();
$savedFile = null;
try {
    $file = $_FILES['image'] ?? null;
    if (!is_array($file)) {
        fail('No image received. Choose an image under 3 MB and check PHP upload_max_filesize/post_max_size.', 422);
    }
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        fail('The image exceeds the server upload limit. Choose a smaller image or increase PHP upload_max_filesize.', 422);
    }
    wbAssert($error === UPLOAD_ERR_OK, 'Image upload was incomplete. Please choose the image again.', 422);
    $size = (int)($file['size'] ?? 0);
    $temporary = (string)($file['tmp_name'] ?? '');
    wbAssert($size > 0 && $size <= 3 * 1024 * 1024, 'Choose a nonempty image under 3 MB', 422);
    wbAssert(is_uploaded_file($temporary), 'Invalid uploaded image', 422);
    wbAssert(class_exists('finfo'), 'Image upload requires the PHP fileinfo extension', 503);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temporary);
    $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    wbAssert($extension !== null, 'Use JPG, PNG or WEBP', 422);
    $dimensions = @getimagesize($temporary);
    wbAssert(is_array($dimensions) && $dimensions[0] > 0 && $dimensions[1] > 0
        && $dimensions[0] <= 6000 && $dimensions[1] <= 6000, 'Invalid image dimensions (maximum 6000 pixels)', 422);
    $directory = dirname(__DIR__, 2) . '/HotelReservationSystem/uploads/avatars';
    wbAssert(is_dir($directory) || @mkdir($directory, 0755, true), 'Could not create avatar folder. Check upload permissions.', 500);
    wbAssert(is_writable($directory), 'Avatar folder is not writable by Apache', 500);
    $name = 'avatar_' . bin2hex(random_bytes(16)) . '.' . $extension;
    $savedFile = $directory . '/' . $name;
    wbAssert(move_uploaded_file($temporary, $savedFile), 'Could not save profile photo', 500);
    $path = 'avatars/' . $name;
    $profile = wbTransaction($pdo, function () use ($pdo, $user, $path) {
        $pdo->prepare('UPDATE users SET avatar_url=? WHERE id=?')->execute([$path, (int)$user->id]);
        return wbActor($pdo, (int)$user->id);
    });
    // A failed DB update rolls back and removes the newly written, unreferenced file.
    $savedFile = null;
    ok($profile, 'Profile photo updated');
} catch (Throwable $error) {
    if ($savedFile !== null && is_file($savedFile)) @unlink($savedFile);
    dbError($error);
}
