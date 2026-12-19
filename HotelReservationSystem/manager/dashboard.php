<?php
require __DIR__ . '/_manager.php';
require_once dirname(__DIR__, 2) . '/lib/dashboard.php';

$val = static function (string $sql, array $p = []) use ($pdo) {
    try { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn() ?: 0; } catch (Throwable $e) { return 0; }
};
$rows = static function (string $sql, array $p = []) use ($pdo): array {
    try { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(); } catch (Throwable $e) { return []; }
};
$h = [$managerHotelId];
$jr = 'FROM reservations r JOIN rooms rm ON rm.id=r.room_id';

$totalRooms  = (int)$val('SELECT COUNT(*) FROM rooms WHERE hotel_id=?', $h);
$available   = (int)$val("SELECT COUNT(*) FROM rooms WHERE hotel_id=? AND LOWER(status)='available'", $h);
$occupied    = (int)$val("SELECT COUNT(*) FROM rooms WHERE hotel_id=? AND LOWER(status) IN ('booked','occupied')", $h);
$unusable    = (int)$val("SELECT COUNT(*) FROM rooms WHERE hotel_id=? AND LOWER(status) IN ('maintenance','inactive')", $h);
$sellable    = max(1, $totalRooms - $unusable);
$occupancy   = $totalRooms ? (int)round($occupied / $sellable * 100) : 0;
$arrivals    = (int)$val("SELECT COUNT(*) $jr WHERE rm.hotel_id=? AND r.check_in=CURDATE() AND r.status<>'cancelled'", $h);
$departures  = (int)$val("SELECT COUNT(*) $jr WHERE rm.hotel_id=? AND r.check_out=CURDATE() AND r.status IN ('confirmed','checked_in','checked_out')", $h);
$pendingBk   = (int)$val("SELECT COUNT(*) $jr WHERE rm.hotel_id=? AND r.status='pending'", $h);
$pendingPay  = (int)$val("SELECT COUNT(*) FROM payments p JOIN reservations r ON r.id=p.reservation_id JOIN rooms rm ON rm.id=r.room_id WHERE rm.hotel_id=? AND p.status='pending'", $h);
$monthRev    = (float)$val("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN reservations r ON r.id=p.reservation_id JOIN rooms rm ON rm.id=r.room_id WHERE rm.hotel_id=? AND p.status='paid' AND p.currency='USD' AND p.paid_at>=DATE_FORMAT(CURDATE(),'%Y-%m-01')", $h);
$guests      = (int)$val("SELECT COUNT(DISTINCT r.user_id) $jr WHERE rm.hotel_id=?", $h);

$cols = 'r.id,r.check_in,r.check_out,r.status,u.name guest_name,rm.room_number';
$arrivalRows   = $rows("SELECT $cols $jr LEFT JOIN users u ON u.id=r.user_id WHERE rm.hotel_id=? AND r.check_in=CURDATE() AND r.status<>'cancelled' ORDER BY rm.room_number LIMIT 8", $h);
$departureRows = $rows("SELECT $cols $jr LEFT JOIN users u ON u.id=r.user_id WHERE rm.hotel_id=? AND r.check_out=CURDATE() AND r.status IN ('confirmed','checked_in','checked_out') ORDER BY rm.room_number LIMIT 8", $h);
$recent        = $rows("SELECT $cols $jr LEFT JOIN users u ON u.id=r.user_id WHERE rm.hotel_id=? ORDER BY r.created_at DESC LIMIT 8", $h);

$charts = ['monthly' => [], 'room_status' => []];
$resStatus = [];
try {
    $charts = wbDashboardCharts($pdo, wbActor($pdo, $managerId));
    $s = $pdo->prepare('SELECT r.status, COUNT(*) total FROM reservations r JOIN rooms rm ON rm.id=r.room_id WHERE rm.hotel_id=? GROUP BY r.status');
    $s->execute($h);
    $resStatus = $s->fetchAll();
} catch (Throwable $e) {
}
$jf = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$chartData = [
    'months'     => array_column($charts['monthly'], 'month'),
    'bookings'   => array_map('intval', array_column($charts['monthly'], 'bookings')),
    'revenue'    => array_map('floatval', array_column($charts['monthly'], 'revenue')),
    'roomLabels' => array_map(static fn($r) => ucfirst($r['status']), $charts['room_status']),
    'roomTotals' => array_map(static fn($r) => (int)$r['total'], $charts['room_status']),
    'resLabels'  => array_map(static fn($r) => ucwords(str_replace('_', ' ', (string)$r['status'])), $resStatus),
    'resTotals'  => array_map(static fn($r) => (int)$r['total'], $resStatus),
];


$stats = [
    ['Occupancy', $occupancy . '%', 'fa-chart-simple', 'blue'],
    ['Revenue this month', '$' . number_format($monthRev, 2), 'fa-sack-dollar', 'green'],
    ['Arrivals today', $arrivals, 'fa-right-to-bracket', ''],
    ['Departures today', $departures, 'fa-right-from-bracket', 'amber'],
    ['Pending bookings', $pendingBk, 'fa-hourglass-half', 'rose'],
    ['Payments to confirm', $pendingPay, 'fa-credit-card', 'rose'],
    ['Rooms (available / total)', $available . ' / ' . $totalRooms, 'fa-bed', 'slate'],
    ['Guests', number_format($guests), 'fa-users', 'blue'],
];

$list = static function (array $items, string $empty): void { ?>
<table><tr><th>Guest</th><th>Room</th><th>Stay</th><th>Status</th></tr>
<?php foreach ($items as $r): ?><tr>
    <td><strong><?= me($r['guest_name'] ?? 'Guest') ?></strong></td>
    <td><?= me($r['room_number'] ?? '-') ?></td>
    <td><small><?= me($r['check_in']) ?> → <?= me($r['check_out']) ?></small></td>
    <td><span class="badge <?= me(strtolower((string)$r['status'])) ?>"><?= me(str_replace('_', ' ', (string)$r['status'])) ?></span></td>
</tr><?php endforeach; ?>
<?php if (!$items): ?><tr><td colspan="4" style="color:var(--muted)"><?= me($empty) ?></td></tr><?php endif; ?>
</table><?php };

managerLayoutStart('Dashboard'); ?>

<div class="grid">
    <?php foreach ($stats as [$label, $value, $icon, $tone]): ?>
    <div class="card stat"><div class="ic <?= me($tone) ?>"><i class="fa-solid <?= me($icon) ?>"></i></div><div><small><?= me($label) ?></small><strong><?= me($value) ?></strong></div></div>
    <?php endforeach; ?>
</div>

<div class="charts">
    <section class="panel"><div class="head"><h2>Monthly bookings</h2><small>Last 6 months</small></div><div class="chart-box"><canvas id="chBookings" role="img" aria-label="Monthly bookings bar chart"></canvas></div></section>
    <section class="panel"><div class="head"><h2>Monthly revenue (USD)</h2><small>Paid receipts</small></div><div class="chart-box"><canvas id="chRevenue" role="img" aria-label="Monthly revenue line chart"></canvas></div></section>
    <section class="panel"><div class="head"><h2>Room status</h2><small>Your hotel</small></div><div class="chart-box"><canvas id="chRooms" role="img" aria-label="Room status chart"></canvas><div class="empty-chart" id="emRooms">No rooms yet.</div></div></section>
    <section class="panel"><div class="head"><h2>Reservation status</h2><small>All time</small></div><div class="chart-box"><canvas id="chRes" role="img" aria-label="Reservation status chart"></canvas><div class="empty-chart" id="emRes">No reservations yet.</div></div></section>
</div>

<div class="cols-2">
    <section class="panel"><div class="head"><h2>Arrivals today</h2><a class="btn gray" href="reservations.php">Bookings</a></div><?php $list($arrivalRows, 'No arrivals today.'); ?></section>
    <section class="panel"><div class="head"><h2>Departures today</h2><a class="btn gray" href="reservations.php">Bookings</a></div><?php $list($departureRows, 'No departures today.'); ?></section>
</div>

<section class="panel">
    <div class="head"><h2>Recent reservations</h2><div style="display:flex;gap:8px"><a class="btn gray" href="booking_create.php"><i class="fa-solid fa-calendar-plus"></i> New booking</a><a class="btn" href="reservations.php">View all</a></div></div>
    <?php $list($recent, 'No reservations yet.'); ?>
</section>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
(function () {
    var d = <?= json_encode($chartData, $jf) ?>;
    if (typeof Chart === 'undefined') return;
    var css = getComputedStyle(document.documentElement);
    var muted = css.getPropertyValue('--muted').trim() || '#64748b';
    var line = css.getPropertyValue('--line').trim() || '#e6eaf3';
    var colors = ['#4f46e5', '#10b981', '#f59e0b', '#ef4444', '#0ea5e9', '#8b5cf6', '#64748b'];
    Chart.defaults.font.family = 'Inter, system-ui, sans-serif';
    Chart.defaults.maintainAspectRatio = false;
    Chart.defaults.color = muted;
    Chart.defaults.borderColor = line;
    new Chart(document.getElementById('chBookings'), {
        type: 'bar',
        data: { labels: d.months, datasets: [{ label: 'Bookings', data: d.bookings, backgroundColor: '#6366f1', borderRadius: 8, maxBarThickness: 44 }] },
        options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });
    new Chart(document.getElementById('chRevenue'), {
        type: 'line',
        data: { labels: d.months, datasets: [{ label: 'Revenue (USD)', data: d.revenue, borderColor: '#10b981', backgroundColor: 'rgba(16,185,129,.15)', fill: true, tension: .35, pointRadius: 4 }] },
        options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { callback: function (v) { return '$' + v; } } } } }
    });
    function donut(canvasId, emptyId, labels, totals) {
        var sum = totals.reduce(function (a, b) { return a + b; }, 0);
        if (!sum) { document.getElementById(canvasId).style.display = 'none'; document.getElementById(emptyId).style.display = 'grid'; return; }
        new Chart(document.getElementById(canvasId), {
            type: 'doughnut',
            data: { labels: labels, datasets: [{ data: totals, backgroundColor: colors, borderWidth: 0 }] },
            options: { cutout: '64%', plugins: { legend: { position: 'bottom' } } }
        });
    }
    donut('chRooms', 'emRooms', d.roomLabels, d.roomTotals);
    donut('chRes', 'emRes', d.resLabels, d.resTotals);
})();
</script>
<?php managerLayoutEnd();
