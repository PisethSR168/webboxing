<?php
declare(strict_types=1);

/** Call only after loading lib/database.php or the API bootstrap. */
function wbRoomScoped(PDO $pdo, int $id, array $actor, bool $lock = false): array
{
    wbAssert(wbStaff($actor), 'Room management requires hotel staff', 403);
    $q = $pdo->prepare('SELECT * FROM rooms WHERE id=?' . ($lock ? ' FOR UPDATE' : ''));
    $q->execute([$id]);
    $room = $q->fetch();
    wbAssert((bool)$room, 'Room not found', 404);
    wbAccess($actor, (int)$room['hotel_id']);
    return $room;
}

function wbRoomActiveGuests(PDO $pdo, int $id): int
{
    $q = $pdo->prepare("SELECT COALESCE(MAX(adults+children),0) FROM reservations WHERE room_id=? AND status IN ('pending','confirmed','checked_in')");
    $q->execute([$id]);
    return (int)$q->fetchColumn();
}

function wbRoomArchive(PDO $pdo, int $id, array $actor): void
{
    $old = wbTransaction($pdo, function () use ($pdo, $id, $actor) {
        $room = wbRoomScoped($pdo, $id, $actor, true);
        wbAssert(wbRoomActiveGuests($pdo, $id) === 0, 'Cancel or complete active bookings before deleting this room', 409);
        wbAssert($room['status'] !== 'occupied', 'Check out this room before deleting it', 409);
        $pdo->prepare("UPDATE rooms SET status='inactive',image=NULL WHERE id=?")->execute([$id]);
        return (string)($room['image'] ?? '');
    });
    wbRoomPhotoCleanup($pdo, $old);
}

function wbRoomRemovePhoto(PDO $pdo, int $id, array $actor): void
{
    $old = wbTransaction($pdo, function () use ($pdo, $id, $actor) {
        $room = wbRoomScoped($pdo, $id, $actor, true);
        $pdo->prepare('UPDATE rooms SET image=NULL WHERE id=?')->execute([$id]);
        return (string)($room['image'] ?? '');
    });
    wbRoomPhotoCleanup($pdo, $old);
}

function wbRoomValidateChange(PDO $pdo, array $room, array $data): void
{
    $guests = wbRoomActiveGuests($pdo, (int)$room['id']);
    if (isset($data['capacity'])) wbAssert((int)$data['capacity'] >= max(1, $guests) && (int)$data['capacity'] <= 255, 'Capacity must fit existing active bookings (maximum 255)', 422);
    $status = (string)($data['status'] ?? $room['status']);
    if ($guests > 0 && $status !== $room['status']) wbAssert(!in_array($status, ['maintenance','inactive'], true), 'Complete or cancel active bookings before taking this room offline', 409);
    if ($room['status'] === 'occupied') wbAssert($status === 'occupied', 'Use check-out to change an occupied room status', 409);
}

/** Delete only unreferenced local room uploads; never accept a filesystem path from a request. */
function wbRoomPhotoCleanup(PDO $pdo, string $stored): void
{
    if (!preg_match('~^(?:rooms/)?((?:room_|image_)[a-zA-Z0-9_-]+\.(?:jpg|jpeg|png|webp))$~D', $stored, $m)) return;
    $name = $m[1];
    foreach (['rooms'=>['image'], 'hotels'=>['image','logo_url'], 'users'=>['avatar_url']] as $table => $columns) {
        $where = implode(' OR ', array_map(static fn($column) => "SUBSTRING_INDEX(REPLACE({$column},CHAR(92),'/'),'/',-1)=?", $columns));
        $q = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE {$where}");
        $q->execute(array_fill(0, count($columns), $name));
        if ((int)$q->fetchColumn() > 0) return;
    }
    $root = realpath(dirname(__DIR__) . '/HotelReservationSystem/uploads/rooms');
    $file = $root === false ? false : realpath($root . '/' . $name);
    if ($file !== false && str_starts_with($file, $root . DIRECTORY_SEPARATOR) && is_file($file)) @unlink($file);
}

function wbRoomUploadPhoto(array $file): ?string
{
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) return null;
    wbAssert($error === UPLOAD_ERR_OK, 'Image upload failed or exceeded the PHP upload limit', 422);
    wbAssert((int)($file['size'] ?? 0) > 0 && (int)$file['size'] <= 3*1024*1024, 'Choose an image under 3 MB', 422);
    $tmp = (string)($file['tmp_name'] ?? '');
    wbAssert(is_uploaded_file($tmp), 'Invalid image upload', 422);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $ext = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime] ?? null;
    $dimensions = @getimagesize($tmp);
    wbAssert($ext !== null && is_array($dimensions) && $dimensions[0] > 0 && $dimensions[1] > 0 && $dimensions[0] <= 6000 && $dimensions[1] <= 6000, 'Use JPG, PNG or WEBP up to 6000 pixels', 422);
    $dir = dirname(__DIR__) . '/HotelReservationSystem/uploads/rooms';
    wbAssert(is_dir($dir) || @mkdir($dir, 0755, true), 'Could not create room image folder', 500);
    wbAssert(is_writable($dir), 'Room upload folder is not writable by Apache', 500);
    $name = 'room_' . bin2hex(random_bytes(16)) . '.' . $ext;
    wbAssert(move_uploaded_file($tmp, $dir . '/' . $name), 'Could not save room image', 500);
    return $name;
}
