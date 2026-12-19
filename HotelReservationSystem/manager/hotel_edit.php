<?php
declare(strict_types=1);
require __DIR__ . '/_manager.php';

/* Manager can edit ONLY the hotel assigned to this account ($managerHotelId).
 * Status (active/inactive) stays admin-only. Only columns that exist in the
 * database are read/written, so older schemas keep working. */
$columns = [];
foreach ($pdo->query('SHOW COLUMNS FROM hotels')->fetchAll() as $c) $columns[] = $c['Field'];

$fields = [
    'name'        => ['Hotel name *', 'text', 150, true],
    'city'        => ['City', 'text', 100, false],
    'address'     => ['Address', 'text', 255, false],
    'phone'       => ['Phone', 'text', 30, false],
    'email'       => ['Email', 'email', 150, false],
    'website'     => ['Website', 'url', 255, false],
    'description' => ['Description', 'textarea', 5000, false],
];
$fields = array_filter($fields, static fn($k) => in_array($k, $columns, true), ARRAY_FILTER_USE_KEY);

$flash = '';
$error = '';
$hotel = managerHotel($pdo, $managerHotelId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    managerVerifyCsrf();
    try {
        $values = [];
        foreach ($fields as $key => [$label, $type, $max, $required]) {
            $v = trim((string)($_POST[$key] ?? ''));
            if ($required && $v === '') throw new RuntimeException('Hotel name is required.');
            if (mb_strlen($v) > $max) throw new RuntimeException(rtrim($label, ' *') . ' is too long.');
            if ($v !== '' && $key === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid email address.');
            if ($v !== '' && $key === 'website' && !preg_match('~^https?://~i', $v)) throw new RuntimeException('Website must start with http:// or https://');
            $values[$key] = $v;
        }
        $set = implode(',', array_map(static fn($k) => "`$k`=?", array_keys($values)));
        $stmt = $pdo->prepare("UPDATE hotels SET $set WHERE id=?");
        $stmt->execute([...array_values($values), $managerHotelId]);
        $flash = 'Hotel information updated successfully.';
        $hotel = managerHotel($pdo, $managerHotelId);
    } catch (Throwable $e) {
        $error = $e->getMessage();
        $hotel = array_merge($hotel, $_POST);
    }
}

managerLayoutStart('Hotel Information'); ?>
<?php if ($flash): ?><div class="flash"><?= me($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="flash error"><?= me($error) ?></div><?php endif; ?>
<section class="panel">
    <div class="head">
        <div>
            <h2>Edit <?= me($hotel['name'] ?? 'your hotel') ?></h2>
            <small style="color:var(--muted)">You can edit your assigned hotel only. To change the logo use <a href="hotel_logo.php">Hotel Logo</a>.</small>
        </div>
        <a class="btn gray" href="rooms.php"><i class="fa-solid fa-bed"></i> Add / manage rooms</a>
    </div>
    <form method="post" class="form-grid">
        <input type="hidden" name="csrf" value="<?= me(managerCsrf()) ?>">
        <?php foreach ($fields as $key => [$label, $type, $max, $required]): ?>
        <div class="field <?= $type === 'textarea' ? 'full' : '' ?>">
            <label for="f_<?= $key ?>"><?= me($label) ?></label>
            <?php if ($type === 'textarea'): ?>
            <textarea id="f_<?= $key ?>" name="<?= $key ?>" rows="5" maxlength="<?= $max ?>"><?= me($hotel[$key] ?? '') ?></textarea>
            <?php else: ?>
            <input id="f_<?= $key ?>" type="<?= $type ?>" name="<?= $key ?>" maxlength="<?= $max ?>" <?= $required ? 'required' : '' ?> value="<?= me($hotel[$key] ?? '') ?>">
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <div class="field full"><button class="btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save hotel</button></div>
    </form>
</section>
<?php managerLayoutEnd();
