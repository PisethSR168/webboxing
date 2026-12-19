<?php
declare(strict_types=1);

require __DIR__ . '/_manager.php';

$flash = '';
$error = '';
$edit = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    managerVerifyCsrf();

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);

            if ($id <= 0) {
                throw new RuntimeException('Invalid room.');
            }

            $stmt = $pdo->prepare(
                'SELECT image FROM rooms WHERE id = ? AND hotel_id = ? LIMIT 1'
            );
            $stmt->execute([$id, $managerHotelId]);
            $oldImage = $stmt->fetchColumn();

            if ($oldImage === false) {
                throw new RuntimeException('Room not found.');
            }

            $delete = $pdo->prepare(
                'DELETE FROM rooms WHERE id = ? AND hotel_id = ?'
            );
            $delete->execute([$id, $managerHotelId]);

            if ($delete->rowCount() === 0) {
                throw new RuntimeException('Unable to delete room.');
            }

            $imagePath = dirname(__DIR__) . '/uploads/rooms/' . basename((string) $oldImage);

            if ($oldImage && is_file($imagePath)) {
                @unlink($imagePath);
            }

            $flash = 'Room deleted successfully.';
        }

        if ($action === 'save') {
            $id = (int) ($_POST['id'] ?? 0);
            $oldImage = trim((string) ($_POST['old_image'] ?? ''));

            $roomNumber = trim((string) ($_POST['room_number'] ?? ''));
            $roomType = trim((string) ($_POST['room_type'] ?? 'Standard'));
            $capacity = max(1, (int) ($_POST['capacity'] ?? 1));
            $price = max(0, (float) ($_POST['price'] ?? 0));
            $description = trim((string) ($_POST['description'] ?? ''));

            $allowedStatuses = [
                'available',
                'booked',
                'occupied',
                'maintenance'
            ];

            $status = strtolower(trim((string) ($_POST['status'] ?? 'available')));

            if (!in_array($status, $allowedStatuses, true)) {
                $status = 'available';
            }

            if ($roomNumber === '') {
                throw new RuntimeException('Room number is required.');
            }

            [$uploadOk, $image, $uploadMessage] = managerUploadRoomImage(
                $_FILES['image'] ?? [],
                $oldImage !== '' ? $oldImage : null
            );

            if (!$uploadOk) {
                throw new RuntimeException($uploadMessage);
            }

            $check = $pdo->prepare(
                'SELECT id FROM rooms
                 WHERE hotel_id = ? AND room_number = ? AND id != ?
                 LIMIT 1'
            );
            $check->execute([$managerHotelId, $roomNumber, $id]);

            if ($check->fetchColumn()) {
                throw new RuntimeException('This room number already exists.');
            }

            if ($id > 0) {
                $update = $pdo->prepare(
                    'UPDATE rooms
                     SET room_number = ?,
                         room_type = ?,
                         capacity = ?,
                         price = ?,
                         status = ?,
                         description = ?,
                         image = ?
                     WHERE id = ? AND hotel_id = ?'
                );

                $update->execute([
                    $roomNumber,
                    $roomType,
                    $capacity,
                    $price,
                    $status,
                    $description,
                    $image,
                    $id,
                    $managerHotelId
                ]);

                $flash = 'Room updated successfully.';
            } else {
                $insert = $pdo->prepare(
                    'INSERT INTO rooms
                    (hotel_id, room_number, room_type, capacity, price, status, description, image)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );

                $insert->execute([
                    $managerHotelId,
                    $roomNumber,
                    $roomType,
                    $capacity,
                    $price,
                    $status,
                    $description,
                    $image
                ]);

                $flash = 'New room created successfully.';
            }
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

if (isset($_GET['edit'])) {
    $roomId = (int) $_GET['edit'];

    $stmt = $pdo->prepare(
        'SELECT * FROM rooms WHERE id = ? AND hotel_id = ? LIMIT 1'
    );
    $stmt->execute([$roomId, $managerHotelId]);

    $edit = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if (!$edit) {
        $error = 'Room not found.';
    }
}

$search = trim((string) ($_GET['search'] ?? ''));

$sql = 'SELECT * FROM rooms WHERE hotel_id = ?';
$params = [$managerHotelId];

if ($search !== '') {
    $sql .= ' AND (room_number LIKE ? OR room_type LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

$sql .= ' ORDER BY room_number ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);

managerLayoutStart($edit ? 'Edit Room' : 'Room Management');
?>

<?php if ($flash): ?>
<div class="flash"><?= me($flash) ?></div>
<?php endif; ?>

<?php if ($error): ?>
<div class="flash error"><?= me($error) ?></div>
<?php endif; ?>

<section class="panel">
    <div class="head">
        <div>
            <h2><?= $edit ? 'Update Room' : 'Add New Room' ?></h2>
            <small><?= $edit ? 'Update room information below.' : 'Create a room for your hotel.' ?></small>
        </div>

        <?php if ($edit): ?>
        <a class="btn gray" href="rooms.php">Cancel Edit</a>
        <?php endif; ?>
    </div>

    <form method="post" enctype="multipart/form-data" class="form-grid">
        <input type="hidden" name="csrf" value="<?= me(managerCsrf()) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= me($edit['id'] ?? '') ?>">
        <input type="hidden" name="old_image" value="<?= me($edit['image'] ?? '') ?>">

        <div class="field">
            <label>Room Number *</label>
            <input required name="room_number" value="<?= me($edit['room_number'] ?? '') ?>" placeholder="Example: 101">
        </div>

        <div class="field">
            <label>Room Type *</label>
            <input required name="room_type" value="<?= me($edit['room_type'] ?? 'Standard') ?>"
                placeholder="Standard, Deluxe, Suite">
        </div>

        <div class="field">
            <label>Capacity *</label>
            <input type="number" min="1" required name="capacity" value="<?= me($edit['capacity'] ?? 1) ?>">
        </div>

        <div class="field">
            <label>Price Per Night (USD) *</label>
            <input type="number" step="0.01" min="0" required name="price" value="<?= me($edit['price'] ?? 0) ?>">
        </div>

        <div class="field">
            <label>Status *</label>
            <select name="status">
                <?php foreach (['available', 'booked', 'occupied', 'maintenance'] as $item): ?>
                <option value="<?= $item ?>" <?= $item === ($edit['status'] ?? 'available') ? 'selected' : '' ?>>
                    <?= ucfirst($item) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label>Room Image</label>
            <input type="file" name="image" accept="image/jpeg,image/png,image/webp"
                onchange="if(this.files[0]) document.getElementById('imagePreview').src = URL.createObjectURL(this.files[0]);">
        </div>

        <div class="field full">
            <label>Description</label>
            <textarea name="description" rows="4"
                placeholder="Describe room facilities..."><?= me($edit['description'] ?? '') ?></textarea>
        </div>

        <div class="field full">
            <img id="imagePreview" class="preview" src="<?= me(managerImage($edit['image'] ?? null)) ?>"
                alt="Room preview">
        </div>

        <div class="field full">
            <button type="submit" class="btn">
                <i class="fa-solid fa-floppy-disk"></i>
                <?= $edit ? 'Update Room' : 'Save Room' ?>
            </button>
        </div>
    </form>
</section>

<section class="panel">
    <div class="head">
        <div>
            <h2>Room List</h2>
            <small><?= count($rooms) ?> room(s) found</small>
        </div>

        <form method="get" class="filters">
            <input name="search" value="<?= me($search) ?>" placeholder="Search room number or type">
            <button class="btn" type="submit">
                <i class="fa-solid fa-magnifying-glass"></i>
                Search
            </button>
        </form>
    </div>

    <div style="overflow:auto">
        <table>
            <thead>
                <tr>
                    <th>Image</th>
                    <th>Room</th>
                    <th>Type</th>
                    <th>Capacity</th>
                    <th>Price / Night</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>
                <?php if (!$rooms): ?>
                <tr>
                    <td colspan="7" style="text-align:center;padding:30px">
                        No rooms found.
                    </td>
                </tr>
                <?php endif; ?>

                <?php foreach ($rooms as $room): ?>
                <tr>
                    <td>
                        <img class="room-image" src="<?= me(managerImage($room['image'] ?? null)) ?>" alt="Room">
                    </td>
                    <td><strong><?= me($room['room_number']) ?></strong></td>
                    <td><?= me($room['room_type']) ?></td>
                    <td><?= me($room['capacity']) ?> guest(s)</td>
                    <td>$<?= number_format((float) $room['price'], 2) ?></td>
                    <td>
                        <span class="badge <?= me(strtolower($room['status'])) ?>">
                            <?= me(ucfirst($room['status'])) ?>
                        </span>
                    </td>
                    <td>
                        <a class="btn gray" href="rooms.php?edit=<?= (int) $room['id'] ?>">
                            Edit
                        </a>

                        <form method="post" style="display:inline"
                            onsubmit="return confirm('Delete room <?= me($room['room_number']) ?>?')">
                            <input type="hidden" name="csrf" value="<?= me(managerCsrf()) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $room['id'] ?>">

                            <button type="submit" class="btn danger">Delete</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php managerLayoutEnd(); ?>