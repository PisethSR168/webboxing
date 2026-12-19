<?php
declare(strict_types=1);
/* Shared account page for manager + staff. Caller sets $pp = [user_id, hotel_id, role_label, csrf, verify(callable), start(callable), end(callable), user_var]. */
$ppUserId = (int)$pp['user_id'];
$ppHotelId = (int)$pp['hotel_id'];

/* Manager edits ONLY their own account. Role and hotel can never be changed here. */
$userCols = [];
foreach ($pdo->query('SHOW COLUMNS FROM users')->fetchAll() as $c) $userCols[] = $c['Field'];
$pwCol = in_array('password_hash', $userCols, true) ? 'password_hash' : 'password';
$hasAvatar = in_array('avatar_url', $userCols, true);
if (!$hasAvatar) {
    // Older databases: add the missing column once so profile photos can be saved.
    try { $pdo->exec('ALTER TABLE users ADD COLUMN avatar_url VARCHAR(255) DEFAULT NULL'); $hasAvatar = true; } catch (Throwable $e) { $hasAvatar = false; }
}

$flash = '';
$error = '';

function wbPanelLoadSelf(PDO $pdo, int $id): array {
    $q = $pdo->prepare('SELECT * FROM users WHERE id=? LIMIT 1');
    $q->execute([$id]);
    return $q->fetch() ?: [];
}
$self = wbPanelLoadSelf($pdo, $ppUserId);

function wbPanelUploadAvatar(array $file, int $userId): string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('Please choose a photo.');
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) throw new RuntimeException('Photo must be 2MB or smaller.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($types[$mime])) throw new RuntimeException('Use JPG, PNG, or WEBP only.');
    $dir = dirname(__DIR__) . '/uploads/avatars';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) throw new RuntimeException('Cannot create avatar folder.');
    if (!is_writable($dir)) throw new RuntimeException('Avatar folder is not writable. Check folder permissions.');
    $name = 'user_' . $userId . '_' . bin2hex(random_bytes(12)) . '.' . $types[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('Could not save the photo.');
    return 'avatars/' . $name;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ($pp['verify'])();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'info') {
            $name = trim((string)($_POST['name'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $phone = trim((string)($_POST['phone'] ?? ''));
            if ($name === '' || mb_strlen($name) > 100) throw new RuntimeException('Enter your name (max 100 characters).');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) throw new RuntimeException('Enter a valid email address.');
            if (mb_strlen($phone) > 30) throw new RuntimeException('Phone number is too long.');
            $q = $pdo->prepare('SELECT id FROM users WHERE email=? AND id<>? LIMIT 1');
            $q->execute([$email, $ppUserId]);
            if ($q->fetchColumn()) throw new RuntimeException('This email is already used by another account.');
            $pdo->prepare('UPDATE users SET name=?,email=?,phone=? WHERE id=?')->execute([$name, $email, $phone, $ppUserId]);
            $flash = 'Profile updated successfully.';
        } elseif ($action === 'password') {
            $current = (string)($_POST['current_password'] ?? '');
            $new = (string)($_POST['new_password'] ?? '');
            $confirm = (string)($_POST['confirm_password'] ?? '');
            if (!password_verify($current, (string)($self[$pwCol] ?? ''))) throw new RuntimeException('Current password is incorrect.');
            if (strlen($new) < 6) throw new RuntimeException('New password must be at least 6 characters.');
            if ($new !== $confirm) throw new RuntimeException('New password and confirmation do not match.');
            $pdo->prepare("UPDATE users SET `$pwCol`=? WHERE id=?")->execute([password_hash($new, PASSWORD_DEFAULT), $ppUserId]);
            $flash = 'Password changed successfully.';
        } elseif ($action === 'avatar' && $hasAvatar) {
            $path = wbPanelUploadAvatar($_FILES['avatar'] ?? [], $ppUserId);
            $old = (string)($self['avatar_url'] ?? '');
            $pdo->prepare('UPDATE users SET avatar_url=? WHERE id=?')->execute([$path, $ppUserId]);
            if (preg_match('~^avatars/[a-zA-Z0-9_.-]+$~', $old)) { $f = dirname(__DIR__) . '/uploads/' . $old; if (is_file($f)) @unlink($f); }
            $flash = 'Profile photo updated.';
        } elseif ($action === 'avatar_delete' && $hasAvatar) {
            $old = (string)($self['avatar_url'] ?? '');
            $pdo->prepare('UPDATE users SET avatar_url=NULL WHERE id=?')->execute([$ppUserId]);
            if (preg_match('~^avatars/[a-zA-Z0-9_.-]+$~', $old)) { $f = dirname(__DIR__) . '/uploads/' . $old; if (is_file($f)) @unlink($f); }
            $flash = 'Profile photo removed.';
        }
        $self = wbPanelLoadSelf($pdo, $ppUserId);
        $_SESSION['user'] = array_merge($_SESSION['user'], ['name' => $self['name'], 'email' => $self['email'], 'phone' => $self['phone'] ?? '', 'avatar_url' => $self['avatar_url'] ?? '']);
        $GLOBALS[$pp['user_var']] = $_SESSION['user'];
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$hq = $pdo->prepare('SELECT * FROM hotels WHERE id=? LIMIT 1'); $hq->execute([$ppHotelId]); $hotel = $hq->fetch() ?: [];
($pp['start'])('My Profile'); ?>
<?php if ($flash): ?><div class="flash"><?= wbPanelEsc($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="flash error"><?= wbPanelEsc($error) ?></div><?php endif; ?>
<?php if (!$hasAvatar): ?><div class="flash error">Profile photos are unavailable: the <code>users.avatar_url</code> column is missing and could not be added automatically. Import <code>database/update-manager-staff.sql</code> in phpMyAdmin.</div><?php endif; ?>
<?php if (!empty($self['avatar_url']) && wbPanelAvatarUrl((string)$self['avatar_url']) === ''): ?><div class="flash error">Your photo is saved in the database (<code><?= wbPanelEsc($self['avatar_url']) ?></code>) but the file was not found in <code>uploads/avatars/</code>. Upload the photo again.</div><?php endif; ?>

<section class="panel">
    <div class="head"><h2>Profile photo</h2></div>
    <div style="display:flex;gap:22px;align-items:center;flex-wrap:wrap">
        <?= wbPanelAvatarHtml($self['avatar_url'] ?? '', (string)($self['name'] ?? 'M'), 96) ?>
        <?php if ($hasAvatar): ?>
        <form method="post" enctype="multipart/form-data" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
            <input type="hidden" name="csrf" value="<?= wbPanelEsc($pp['csrf']) ?>"><input type="hidden" name="action" value="avatar">
            <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required>
            <button class="btn" type="submit"><i class="fa-solid fa-upload"></i> Upload photo</button>
        </form>
        <?php if (!empty($self['avatar_url'])): ?>
        <form method="post" onsubmit="return confirm('Remove your profile photo?')">
            <input type="hidden" name="csrf" value="<?= wbPanelEsc($pp['csrf']) ?>"><input type="hidden" name="action" value="avatar_delete">
            <button class="btn danger" type="submit"><i class="fa-solid fa-trash"></i> Remove</button>
        </form>
        <?php endif; ?>
        <small style="color:var(--muted)">JPG, PNG or WEBP · max 2MB</small>
        <?php endif; ?>
    </div>
</section>

<section class="panel">
    <div class="head"><h2>Account information</h2><small style="color:var(--muted)">Hotel: <?= wbPanelEsc($hotel['name'] ?? '-') ?> · Role: <?= wbPanelEsc($pp['role_label']) ?></small></div>
    <form method="post" class="form-grid">
        <input type="hidden" name="csrf" value="<?= wbPanelEsc($pp['csrf']) ?>"><input type="hidden" name="action" value="info">
        <div class="field"><label>Full name *</label><input required name="name" maxlength="100" value="<?= wbPanelEsc($self['name'] ?? '') ?>"></div>
        <div class="field"><label>Email *</label><input required type="email" name="email" maxlength="150" value="<?= wbPanelEsc($self['email'] ?? '') ?>"></div>
        <div class="field"><label>Phone</label><input name="phone" maxlength="30" value="<?= wbPanelEsc($self['phone'] ?? '') ?>"></div>
        <div class="field"><label>&nbsp;</label><button class="btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save profile</button></div>
    </form>
</section>

<section class="panel">
    <div class="head"><h2>Change password</h2></div>
    <form method="post" class="form-grid" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= wbPanelEsc($pp['csrf']) ?>"><input type="hidden" name="action" value="password">
        <div class="field full"><label>Current password</label><input required type="password" name="current_password" autocomplete="current-password"></div>
        <div class="field"><label>New password (min 6)</label><input required type="password" name="new_password" minlength="6" autocomplete="new-password"></div>
        <div class="field"><label>Confirm new password</label><input required type="password" name="confirm_password" minlength="6" autocomplete="new-password"></div>
        <div class="field full"><button class="btn" type="submit"><i class="fa-solid fa-key"></i> Update password</button></div>
    </form>
</section>
<?php ($pp['end'])();
