<?php
require __DIR__ . '/_manager.php';
$hotel = managerHotel($pdo, $managerHotelId);
$message = ''; $error = '';
function managerUploadHotelLogo(array $file): string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('Please choose a logo image.');
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) throw new RuntimeException('Logo must be 5MB or smaller.');
    $f = new finfo(FILEINFO_MIME_TYPE); $mime = $f->file($file['tmp_name']);
    $types = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if (!isset($types[$mime])) throw new RuntimeException('Use JPG, PNG, or WEBP only.');
    $dir = dirname(__DIR__) . '/uploads/hotels';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('Cannot create uploads/hotels folder.');
    if (!is_writable($dir)) throw new RuntimeException('uploads/hotels is not writable. Check XAMPP folder permissions.');
    $name = 'hotel_' . bin2hex(random_bytes(12)) . '.' . $types[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('Could not save the logo.');
    return $name;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    managerVerifyCsrf();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'upload') {
            $new = managerUploadHotelLogo($_FILES['hotel_logo'] ?? []);
            $old = (string)($hotel['image'] ?? '');
            $q = $pdo->prepare('UPDATE hotels SET image=? WHERE id=?'); $q->execute([$new, $managerHotelId]);
            if ($old && basename($old) === $old) { $oldPath = dirname(__DIR__) . '/uploads/hotels/' . $old; if (is_file($oldPath)) @unlink($oldPath); }
            $message = 'Hotel logo updated successfully.';
        } elseif ($action === 'delete') {
            $old = (string)($hotel['image'] ?? '');
            $q = $pdo->prepare("UPDATE hotels SET image='' WHERE id=?"); $q->execute([$managerHotelId]);
            if ($old && basename($old) === $old) { $oldPath = dirname(__DIR__) . '/uploads/hotels/' . $old; if (is_file($oldPath)) @unlink($oldPath); }
            $message = 'Hotel logo deleted successfully.';
        }
        $hotel = managerHotel($pdo, $managerHotelId);
    } catch (Throwable $e) { $error = $e->getMessage(); }
}
managerLayoutStart('Hotel Logo'); ?>
<section class="panel"><div class="head"><div><h2><?=me($hotel['name'] ?? 'My Hotel')?> — Logo Management</h2><p style="color:var(--muted)">You can manage the logo of your assigned hotel only.</p></div></div>
<?php if ($message): ?><div class="flash"><?=me($message)?></div><?php endif; ?>
<?php if ($error): ?><div class="flash error"><?=me($error)?></div><?php endif; ?>
<div style="display:flex;align-items:center;gap:24px;flex-wrap:wrap;margin:20px 0">
<?php if (!empty($hotel['image'])): ?><img src="../uploads/hotels/<?=me(rawurlencode(basename((string)$hotel['image'])))?>" alt="Hotel logo" style="width:180px;height:150px;object-fit:contain;background:#fff;border:1px solid var(--line);border-radius:14px;padding:10px">
<?php else: ?><div style="width:180px;height:150px;display:grid;place-items:center;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:14px;color:var(--muted)"><i class="fa-solid fa-hotel" style="font-size:40px"></i><br>No logo</div><?php endif; ?>
<div><strong>Current Hotel Logo</strong><p style="color:var(--muted)">JPG, PNG or WEBP · Maximum 5MB</p></div></div>
<form method="post" enctype="multipart/form-data" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap"><input type="hidden" name="csrf" value="<?=me(managerCsrf())?>"><input type="hidden" name="action" value="upload"><input type="file" name="hotel_logo" accept="image/jpeg,image/png,image/webp" required><button class="btn" type="submit"><i class="fa-solid fa-upload"></i> Upload / Change Logo</button></form>
<?php if (!empty($hotel['image'])): ?><form method="post" onsubmit="return confirm('Delete your hotel logo?')" style="margin-top:14px"><input type="hidden" name="csrf" value="<?=me(managerCsrf())?>"><input type="hidden" name="action" value="delete"><button class="btn danger" type="submit"><i class="fa-solid fa-trash"></i> Delete Logo</button></form><?php endif; ?>
</section><?php managerLayoutEnd(); ?>
