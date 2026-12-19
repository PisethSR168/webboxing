<?php
declare(strict_types=1);

/* Required variables from the calling staff/manager page:
 * $bookingHotelId, $bookingCsrf, $bookingVerify, $bookingEscape,
 * $bookingLayoutStart, $bookingLayoutEnd, $bookingActorLabel. */
$bookingFlash = '';
$bookingError = '';
$bookingToday = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $verify = $bookingVerify;
    $verify();
    $guestId = (int)($_POST['user_id'] ?? 0);
    $roomId = (int)($_POST['room_id'] ?? 0);
    $checkIn = trim((string)($_POST['check_in'] ?? ''));
    $checkOut = trim((string)($_POST['check_out'] ?? ''));
    $adults = max(1, min(10, (int)($_POST['adults'] ?? 1)));
    $children = max(0, min(10, (int)($_POST['children'] ?? 0)));
    $notes = trim((string)($_POST['notes'] ?? ''));

    try {
        $in = new DateTimeImmutable($checkIn);
        $out = new DateTimeImmutable($checkOut);
        if ($in < new DateTimeImmutable('today') || $out <= $in) throw new RuntimeException('Choose valid future check-in and check-out dates.');
        $guest = $pdo->prepare("SELECT id FROM users WHERE id=? AND LOWER(role)='user' AND status='active' LIMIT 1");
        $guest->execute([$guestId]);
        if (!$guest->fetch()) throw new RuntimeException('Please select an active guest account.');
        $room = $pdo->prepare("SELECT id,price,capacity FROM rooms WHERE id=? AND hotel_id=? AND LOWER(status)='available' LIMIT 1");
        $room->execute([$roomId, $bookingHotelId]);
        $room = $room->fetch(PDO::FETCH_ASSOC);
        if (!$room) throw new RuntimeException('Please select an available room from this hotel.');
        if ((int)$room['capacity'] > 0 && $adults + $children > (int)$room['capacity']) throw new RuntimeException('Guest count exceeds the room capacity.');

        $pdo->beginTransaction();
        $overlap = $pdo->prepare("SELECT id FROM reservations WHERE room_id=? AND status IN ('pending','confirmed','checked_in') AND check_in < ? AND check_out > ? LIMIT 1 FOR UPDATE");
        $overlap->execute([$roomId, $checkOut, $checkIn]);
        if ($overlap->fetch()) throw new RuntimeException('This room is already reserved for those dates.');
        $nights = max(1, (int)$in->diff($out)->days);
        $total = $nights * (float)$room['price'];
        $note = trim($notes . ($notes === '' ? '' : "\n") . 'Created by ' . $bookingActorLabel . '.');
        $create = $pdo->prepare("INSERT INTO reservations (user_id,room_id,check_in,check_out,adults,children,status,payment_status,payment_method,total_amount,notes,created_at) VALUES (?,?,?,?,?,?,'pending','unpaid','cash',?,?,CURRENT_TIMESTAMP)");
        $create->execute([$guestId,$roomId,$checkIn,$checkOut,$adults,$children,$total,$note]);
        $reservationId = (int)$pdo->lastInsertId();
        $transactionId = 'MANUAL-' . $reservationId . '-' . strtoupper(bin2hex(random_bytes(3)));
        $payment = $pdo->prepare("INSERT INTO payments (reservation_id,transaction_id,amount,currency,provider,status,created_at) VALUES (?,?,?,'USD','cash','pending',CURRENT_TIMESTAMP)");
        $payment->execute([$reservationId,$transactionId,$total]);
        $pdo->commit();
        $bookingFlash = 'Booking #' . $reservationId . ' was created. Confirm its pending payment after receiving payment.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $bookingError = $e->getMessage();
    }
}

$guests = $pdo->query("SELECT id,name,email FROM users WHERE LOWER(role)='user' AND status='active' ORDER BY name,email")->fetchAll(PDO::FETCH_ASSOC);
$rooms = $pdo->prepare("SELECT id,room_number,room_type,price,capacity FROM rooms WHERE hotel_id=? AND LOWER(status)='available' ORDER BY room_number");
$rooms->execute([$bookingHotelId]);
$rooms = $rooms->fetchAll(PDO::FETCH_ASSOC);
$start = $bookingLayoutStart; $end = $bookingLayoutEnd; $e = $bookingEscape;
$start('Add Guest Booking');
?>
<?php if ($bookingFlash): ?><div class="flash"><?= $e($bookingFlash) ?></div><?php endif; ?>
<?php if ($bookingError): ?><div class="flash" style="background:#fef2f2;color:#b91c1c"><?= $e($bookingError) ?></div><?php endif; ?>
<section class="panel">
  <div class="head"><div><h2>Create booking for a guest</h2><small>Select the guest and an available room at your hotel. The payment stays pending until confirmed.</small></div></div>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= $e($bookingCsrf) ?>">
    <div class="field full"><label>Guest account *</label><select name="user_id" required><option value="">Select guest</option><?php foreach ($guests as $guest): ?><option value="<?= (int)$guest['id'] ?>"><?= $e($guest['name'] ?: $guest['email']) ?> · <?= $e($guest['email']) ?></option><?php endforeach; ?></select></div>
    <div class="field full"><label>Available room *</label><select name="room_id" required><option value="">Select room</option><?php foreach ($rooms as $room): ?><option value="<?= (int)$room['id'] ?>">Room <?= $e($room['room_number']) ?> · <?= $e($room['room_type']) ?> · $<?= number_format((float)$room['price'],2) ?>/night · <?= (int)$room['capacity'] ?> guests</option><?php endforeach; ?></select></div>
    <div class="field"><label>Check-in *</label><input type="date" name="check_in" min="<?= $bookingToday ?>" required></div>
    <div class="field"><label>Check-out *</label><input type="date" name="check_out" min="<?= $bookingToday ?>" required></div>
    <div class="field"><label>Adults *</label><input type="number" name="adults" min="1" max="10" value="1" required></div>
    <div class="field"><label>Children</label><input type="number" name="children" min="0" max="10" value="0" required></div>
    <div class="field full"><label>Special request / note</label><textarea name="notes" rows="4" placeholder="Optional guest request"></textarea></div>
    <div class="field full"><button class="btn" type="submit"><i class="fa-solid fa-calendar-plus"></i> Create pending booking</button></div>
  </form>
</section>
<?php $end(); ?>
