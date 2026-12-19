<?php

declare(strict_types=1);
require_once __DIR__ . '/_admin.php';

function dashboardValue(PDO $pdo, string $sql): float
{
    $s = $pdo->prepare($sql);
    $s->execute();
    return (float)$s->fetchColumn();
}
function dashboardRows(PDO $pdo, string $sql): array
{
    $s = $pdo->prepare($sql);
    $s->execute();
    return $s->fetchAll(PDO::FETCH_ASSOC);
}
function dashboardStatus(string $value): string
{
    return ucfirst(str_replace('_', ' ', strtolower($value)));
}

require_once dirname(__DIR__, 2) . '/lib/dashboard.php';
$charts = ['monthly' => [], 'room_status' => []];
$admin = $_SESSION['user'];
$adminName = trim((string)($admin['name'] ?? 'Admin')) ?: 'Admin';
$userName = $adminName;
$userInitial = strtoupper(substr($adminName, 0, 1));
$userRole = 'Administrator';
try {
    $charts = wbDashboardCharts($pdo, wbActor($pdo, (int)$_SESSION['user']['id']));
    $metrics = [
        'hotels' => dashboardValue($pdo, "SELECT COUNT(*) FROM hotels WHERE status='active'"),
        'rooms' => dashboardValue($pdo, 'SELECT COUNT(*) FROM rooms'),
        'available_rooms' => dashboardValue($pdo, "SELECT COUNT(*) FROM rooms WHERE status='available'"),
        'reservations' => dashboardValue($pdo, "SELECT COUNT(*) FROM reservations WHERE status IN ('pending','confirmed')"),
        'pending_payments' => dashboardValue($pdo, "SELECT COUNT(*) FROM payments WHERE status='pending'"),
        'revenue' => dashboardValue($pdo, "SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid'"),
        'staff' => dashboardValue($pdo, "SELECT COUNT(*) FROM users WHERE role IN ('manager','staff') AND status='active'"),
    ];
    $recentReservations = dashboardRows($pdo, "SELECT r.id,r.check_in,r.check_out,r.status,r.payment_status,r.total_amount,u.name guest_name,rm.room_number,h.name hotel_name FROM reservations r LEFT JOIN users u ON u.id=r.user_id INNER JOIN rooms rm ON rm.id=r.room_id INNER JOIN hotels h ON h.id=rm.hotel_id ORDER BY r.created_at DESC,r.id DESC LIMIT 6");
    $hotelSummary = dashboardRows($pdo, "SELECT h.name,h.status,COUNT(r.id) rooms,SUM(r.status='available') available_rooms FROM hotels h LEFT JOIN rooms r ON r.hotel_id=h.id GROUP BY h.id,h.name,h.status ORDER BY h.created_at DESC LIMIT 5");
} catch (Throwable $e) {
    $metrics = array_fill_keys(['hotels', 'rooms', 'available_rooms', 'reservations', 'pending_payments', 'revenue', 'staff'], 0);
    $recentReservations = [];
    $hotelSummary = [];
    $dashboardError = 'Please import the updated database file, then refresh this page.';
}
$notificationCount = (int)$metrics['reservations'] + (int)$metrics['pending_payments'];
$pendingReservations = (int)$metrics['reservations'];
$maintenanceRooms = 0;
ob_start();
?>
<section class="admin-dashboard">
    <div class="dashboard-hero">
        <div><span class="eyebrow">HOTEL OPERATIONS</span>
            <h1>Good day, <?= ae($adminName) ?> <span>✦</span></h1>
            <p>Here is a live overview of your hotels, bookings and revenue.</p>
        </div>
        <div class="hero-actions"><a class="button button-dark" href="reservations.php">View bookings →</a></div>
    </div>
    <?php if (!empty($dashboardError)): ?><div class="dashboard-alert">⚠ <?= ae($dashboardError) ?></div><?php endif; ?>
    <div class="metric-grid">
        <article class="metric-card blue">
            <div class="metric-icon">🏨</div><span>Active
                hotels</span><strong><?= number_format($metrics['hotels']) ?></strong><small>Properties online</small>
        </article>
        <article class="metric-card purple">
            <div class="metric-icon">🛏️</div><span>Available
                rooms</span><strong><?= number_format($metrics['available_rooms']) ?><em>/
                    <?= number_format($metrics['rooms']) ?></em></strong><small>Ready for booking</small>
        </article>
        <article class="metric-card orange">
            <div class="metric-icon">📅</div><span>Open
                bookings</span><strong><?= number_format($metrics['reservations']) ?></strong><small>Pending and
                confirmed</small>
        </article>
        <article class="metric-card green">
            <div class="metric-icon">💵</div><span>Paid
                revenue</span><strong>$<?= number_format($metrics['revenue'], 2) ?></strong><small>Successful
                payments</small>
        </article>
    </div>
    <?php require dirname(__DIR__) . '/includes/dashboard_charts.php'; ?>
    <div class="insight-grid">
        <article class="panel performance-panel">
            <div class="panel-heading">
                <div><span class="eyebrow">SYSTEM HEALTH</span>
                    <h2>Today’s operations</h2>
                </div><span class="live-dot">Live</span>
            </div>
            <div class="progress-block">
                <div><span>Room
                        availability</span><strong><?= $metrics['rooms'] > 0 ? number_format(($metrics['available_rooms'] / $metrics['rooms']) * 100, 0) : 0 ?>%</strong>
                </div>
                <div class="progress"><i
                        style="width:<?= $metrics['rooms'] > 0 ? min(100, ($metrics['available_rooms'] / $metrics['rooms']) * 100) : 0 ?>%"></i>
                </div>
            </div>
            <div class="mini-metrics">
                <div><b><?= number_format($metrics['staff']) ?></b><span>Active team</span></div>
                <div><b><?= number_format($metrics['pending_payments']) ?></b><span>Awaiting payment</span></div>
                <div><b><?= number_format($metrics['rooms']) ?></b><span>Total rooms</span></div>
            </div>
        </article>
        <article class="panel quick-panel">
            <div class="panel-heading">
                <div><span class="eyebrow">QUICK ACTIONS</span>
                    <h2>Manage faster</h2>
                </div>
            </div><a href="hotels.php#addHotel">🏨 <span><b>Create a hotel</b><small>Add hotel, manager, staff and first
                        room</small></span> →</a><a href="rooms.php">🛏️ <span><b>Manage rooms</b><small>Update rates
                        and room availability</small></span> →</a><a href="payments.php">💳 <span><b>Review
                        payments</b><small>Check Bakong payment status</small></span> →</a>
        </article>
    </div>
    <div class="content-grid">
        <article class="panel table-panel">
            <div class="panel-heading">
                <div><span class="eyebrow">LATEST ACTIVITY</span>
                    <h2>Recent reservations</h2>
                </div><a href="reservations.php">All reservations →</a>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Guest & hotel</th>
                            <th>Stay</th>
                            <th>Amount</th>
                            <th>Booking</th>
                            <th>Payment</th>
                        </tr>
                    </thead>
                    <tbody><?php foreach ($recentReservations as $r): ?><tr>
                            <td><b><?= ae($r['guest_name'] ?: 'Guest') ?></b><small><?= ae($r['hotel_name']) ?> · Room
                                    <?= ae($r['room_number']) ?></small></td>
                            <td><?= ae(date('d M', strtotime($r['check_in']))) ?><small>to
                                    <?= ae(date('d M Y', strtotime($r['check_out']))) ?></small></td>
                            <td><b>$<?= number_format((float)$r['total_amount'], 2) ?></b></td>
                            <td><span
                                    class="badge <?= ae($r['status']) ?>"><?= ae(dashboardStatus($r['status'])) ?></span>
                            </td>
                            <td><span
                                    class="badge payment <?= ae($r['payment_status']) ?>"><?= ae(dashboardStatus($r['payment_status'])) ?></span>
                            </td>
                        </tr><?php endforeach; ?><?php if (!$recentReservations): ?><tr>
                            <td class="empty" colspan="5">No reservations yet. New reservations will appear here.</td>
                        </tr><?php endif; ?></tbody>
                </table>
            </div>
        </article>
        <article class="panel hotel-panel">
            <div class="panel-heading">
                <div><span class="eyebrow">PORTFOLIO</span>
                    <h2>Hotel summary</h2>
                </div><a href="hotels.php">Manage →</a>
            </div><?php foreach ($hotelSummary as $h): ?><div class="hotel-row">
                <div class="hotel-mark"><?= strtoupper(substr($h['name'], 0, 1)) ?></div>
                <div><b><?= ae($h['name']) ?></b><small><?= number_format((int)$h['available_rooms']) ?> available of
                        <?= number_format((int)$h['rooms']) ?> rooms</small></div><span
                    class="hotel-state <?= ae($h['status']) ?>"><?= ae(ucfirst($h['status'])) ?></span>
            </div><?php endforeach; ?><?php if (!$hotelSummary): ?><p class="empty-list">Add your first hotel to see its
                room summary.</p><?php endif; ?>
        </article>
    </div>
</section>
<style>
.admin-dashboard {
    padding: 32px;
    max-width: 1680px;
    margin: auto
}

.dashboard-hero {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
    padding: 30px 34px;
    border-radius: 24px;
    background: radial-gradient(circle at 80% 0, #8b5cf6 0, transparent 34%), linear-gradient(120deg, #0f172a, #243b78);
    color: #fff;
    box-shadow: 0 22px 42px rgba(30, 41, 59, .15)
}

.eyebrow {
    font-size: 10px;
    letter-spacing: .13em;
    font-weight: 800;
    color: #64748b
}

.dashboard-hero .eyebrow {
    color: #c4b5fd
}

.dashboard-hero h1 {
    font-size: 30px;
    margin: 9px 0
}

.dashboard-hero h1 span {
    color: #fbbf24
}

.dashboard-hero p {
    margin: 0;
    color: #dbeafe
}

.hero-actions {
    display: flex;
    gap: 10px
}

.button {
    padding: 12px 16px;
    border-radius: 11px;
    font-weight: 800;
    font-size: 13px
}

.button-light {
    background: #fff;
    color: #1e293b
}

.button-dark {
    border: 1px solid rgba(255, 255, 255, .24);
    background: rgba(255, 255, 255, .11)
}

.dashboard-alert {
    margin-top: 20px;
    padding: 13px 16px;
    border-radius: 12px;
    background: #fff7ed;
    color: #9a3412
}

.metric-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin: 24px 0
}

.metric-card,
.panel {
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 18px;
    box-shadow: 0 8px 30px rgba(15, 23, 42, .04)
}

.metric-card {
    padding: 21px;
    position: relative;
    overflow: hidden
}

.metric-card:after {
    content: "";
    position: absolute;
    inset: auto -14px -22px auto;
    width: 84px;
    height: 84px;
    border-radius: 50%;
    background: currentColor;
    opacity: .06
}

.metric-card.blue {
    color: #2563eb
}

.metric-card.purple {
    color: #7c3aed
}

.metric-card.orange {
    color: #d97706
}

.metric-card.green {
    color: #059669
}

.metric-card span,
.metric-card small {
    display: block;
    color: var(--text2);
    font-size: 12px
}

.metric-card strong {
    display: block;
    margin: 12px 0 5px;
    font-size: 25px;
    color: var(--text)
}

.metric-card strong em {
    font-size: 12px;
    font-style: normal;
    color: var(--muted)
}

.metric-icon {
    font-size: 20px
}

.insight-grid,
.content-grid {
    display: grid;
    grid-template-columns: 1.25fr .95fr;
    gap: 17px;
    margin-bottom: 17px
}

.panel {
    padding: 23px
}

.panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: start;
    gap: 10px
}

.panel-heading h2 {
    margin: 6px 0 20px;
    font-size: 18px
}

.panel-heading>a {
    font-size: 12px;
    font-weight: 800;
    color: var(--primary)
}

.live-dot {
    background: #ecfdf5;
    color: #047857;
    padding: 6px 9px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800
}

.live-dot:before {
    content: "";
    display: inline-block;
    width: 6px;
    height: 6px;
    margin-right: 5px;
    background: #10b981;
    border-radius: 100%
}

.progress-block>div:first-child {
    display: flex;
    justify-content: space-between;
    font-size: 13px
}

.progress {
    height: 9px;
    margin: 11px 0 22px;
    border-radius: 9px;
    background: #e8edf5;
    overflow: hidden
}

.progress i {
    display: block;
    height: 100%;
    border-radius: inherit;
    background: linear-gradient(90deg, #4f46e5, #8b5cf6)
}

.mini-metrics {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 10px
}

.mini-metrics div {
    padding: 13px;
    border-radius: 11px;
    background: #f8fafc
}

.dark .mini-metrics div {
    background: #0b1220
}

.mini-metrics b,
.mini-metrics span {
    display: block
}

.mini-metrics b {
    font-size: 18px
}

.mini-metrics span {
    font-size: 10px;
    color: var(--muted);
    margin-top: 5px
}

.quick-panel>a {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 11px 0;
    border-top: 1px solid var(--border);
    font-size: 18px
}

.quick-panel>a span {
    flex: 1
}

.quick-panel b,
.quick-panel small {
    display: block
}

.quick-panel b {
    font-size: 12px
}

.quick-panel small {
    margin-top: 3px;
    font-size: 10px;
    color: var(--muted)
}

.table-panel {
    overflow: hidden
}

.table-wrap {
    margin: 0 -23px -23px;
    overflow: auto
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px
}

th {
    padding: 12px 23px;
    text-align: left;
    background: #f8fafc;
    color: var(--muted);
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .07em
}

td {
    padding: 15px 23px;
    border-top: 1px solid var(--border);
    font-size: 12px
}

td b,
td small {
    display: block
}

td small {
    color: var(--muted);
    font-size: 10px;
    margin-top: 3px
}

.badge {
    display: inline-block;
    padding: 5px 8px;
    border-radius: 20px;
    background: #f1f5f9;
    color: #475569;
    font-size: 10px;
    font-weight: 800
}

.badge.pending {
    background: #fff7ed;
    color: #c2410c
}

.badge.confirmed,
.badge.paid {
    background: #ecfdf5;
    color: #047857
}

.badge.cancelled,
.badge.failed {
    background: #fef2f2;
    color: #b91c1c
}

.badge.checked_in {
    background: #eff6ff;
    color: #1d4ed8
}

.empty {
    text-align: center;
    padding: 36px;
    color: var(--muted) !important
}

.hotel-row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 0;
    border-top: 1px solid var(--border)
}

.hotel-mark {
    width: 35px;
    height: 35px;
    display: grid;
    place-items: center;
    border-radius: 10px;
    background: #eef2ff;
    color: #4f46e5;
    font-size: 13px;
    font-weight: 800
}

.hotel-row>div:nth-child(2) {
    flex: 1
}

.hotel-row b,
.hotel-row small {
    display: block
}

.hotel-row b {
    font-size: 12px
}

.hotel-row small,
.empty-list {
    font-size: 10px;
    color: var(--muted);
    margin-top: 3px
}

.hotel-state {
    font-size: 10px;
    font-weight: 800;
    color: #64748b
}

.hotel-state.active {
    color: #059669
}

@media(max-width:1050px) {
    .metric-grid {
        grid-template-columns: repeat(2, 1fr)
    }

    .content-grid,
    .insight-grid {
        grid-template-columns: 1fr
    }
}

@media(max-width:650px) {
    .admin-dashboard {
        padding: 17px
    }

    .dashboard-hero {
        padding: 24px;
        align-items: start;
        flex-direction: column
    }

    .dashboard-hero h1 {
        font-size: 25px
    }

    .hero-actions {
        width: 100%;
        flex-direction: column;
        text-align: center
    }

    .metric-grid {
        grid-template-columns: 1fr
    }

    .mini-metrics {
        grid-template-columns: 1fr
    }

    .panel {
        padding: 18px
    }

    .table-wrap {
        margin: 0 -18px -18px
    }
}
</style>
<?php $pageContent = ob_get_clean();
require_once dirname(__DIR__) . '/includes/header-sidebar.php';