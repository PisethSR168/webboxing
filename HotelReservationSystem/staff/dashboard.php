<?php
require __DIR__ . '/_staff.php';

$val = static function (string $sql) use ($pdo, $staffHotelId) {
    try { $s = $pdo->prepare($sql); $s->execute([$staffHotelId]); return $s->fetchColumn() ?: 0; } catch (Throwable $e) { return 0; }
};
$rows = static function (string $sql) use ($pdo, $staffHotelId): array {
    try { $s = $pdo->prepare($sql); $s->execute([$staffHotelId]); return $s->fetchAll(); } catch (Throwable $e) { return []; }
};
$jr = 'FROM reservations r JOIN rooms rm ON rm.id=r.room_id';
$stats = [
    ['Check-ins today',  $val("SELECT COUNT(*) $jr WHERE rm.hotel_id=? AND r.check_in=CURDATE() AND r.status<>'cancelled'"), 'fa-right-to-bracket', 'green'],
    ['Check-outs today', $val("SELECT COUNT(*) $jr WHERE rm.hotel_id=? AND r.check_out=CURDATE() AND r.status IN ('confirmed','checked_in','checked_out')"), 'fa-right-from-bracket', 'amber'],
    ['Pending bookings', $val("SELECT COUNT(*) $jr WHERE rm.hotel_id=? AND r.status='pending'"), 'fa-hourglass-half', 'rose'],
    ['Payments to check', $val("SELECT COUNT(*) FROM payments p JOIN reservations r ON r.id=p.reservation_id JOIN rooms rm ON rm.id=r.room_id WHERE rm.hotel_id=? AND p.status='pending'"), 'fa-credit-card', 'rose'],
    ['Available rooms',  $val("SELECT COUNT(*) FROM rooms WHERE hotel_id=? AND LOWER(status)='available'"), 'fa-bed', 'blue'],
    ['Total bookings',   $val("SELECT COUNT(*) $jr WHERE rm.hotel_id=?"), 'fa-calendar-check', ''],
];
$cols = 'r.id,r.check_in,r.check_out,r.status,u.name guest_name,rm.room_number';
$arrivals   = $rows("SELECT $cols $jr LEFT JOIN users u ON u.id=r.user_id WHERE rm.hotel_id=? AND r.check_in=CURDATE() AND r.status<>'cancelled' ORDER BY rm.room_number LIMIT 10");
$departures = $rows("SELECT $cols $jr LEFT JOIN users u ON u.id=r.user_id WHERE rm.hotel_id=? AND r.check_out=CURDATE() AND r.status IN ('confirmed','checked_in','checked_out') ORDER BY rm.room_number LIMIT 10");

$list = static function (array $items, string $empty): void { ?>
<table><tr><th>Guest</th><th>Room</th><th>Status</th></tr>
<?php foreach ($items as $r): ?><tr>
    <td><strong><?= se($r['guest_name'] ?? 'Guest') ?></strong><br><small>#<?= (int)$r['id'] ?> · <?= se($r['check_in']) ?> → <?= se($r['check_out']) ?></small></td>
    <td><?= se($r['room_number'] ?? '-') ?></td>
    <td><span class="badge <?= se(strtolower((string)$r['status'])) ?>"><?= se(str_replace('_', ' ', (string)$r['status'])) ?></span></td>
</tr><?php endforeach; ?>
<?php if (!$items): ?><tr><td colspan="3" style="color:var(--muted)"><?= se($empty) ?></td></tr><?php endif; ?>
</table><?php };

staffStart('Staff Dashboard'); ?>
<div class="grid">
    <?php foreach ($stats as [$label, $value, $icon, $tone]): ?>
    <div class="card stat"><div class="ic <?= se($tone) ?>"><i class="fa-solid <?= se($icon) ?>"></i></div><div><small><?= se($label) ?></small><strong><?= se(number_format((float)$value)) ?></strong></div></div>
    <?php endforeach; ?>
</div>

<div class="panel">
    <div class="head"><h2>Quick actions</h2></div>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
        <a class="btn ok" href="checkin.php"><i class="fa-solid fa-right-to-bracket"></i> Check in guest</a>
        <a class="btn warn" href="checkout.php"><i class="fa-solid fa-right-from-bracket"></i> Check out guest</a>
        <a class="btn" href="booking_create.php"><i class="fa-solid fa-calendar-plus"></i> New booking</a>
        <a class="btn gray" href="reservations.php"><i class="fa-solid fa-calendar-check"></i> Check bookings</a>
        <a class="btn gray" href="payments.php"><i class="fa-solid fa-credit-card"></i> Check payments</a>
    </div>
</div>

<div class="cols-2">
    <section class="panel"><div class="head"><h2>Arrivals today</h2></div><?php $list($arrivals, 'No arrivals today.'); ?></section>
    <section class="panel"><div class="head"><h2>Departures today</h2></div><?php $list($departures, 'No departures today.'); ?></section>
</div>
<?php staffEnd();
