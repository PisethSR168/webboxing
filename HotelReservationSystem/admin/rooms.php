<?php
declare(strict_types=1);

require_once __DIR__ . '/_admin.php';
require_once dirname(__DIR__,2).'/lib/media.php';

/* Room Management uses rooms.image and rooms.description from the existing schema. */
$admin = $_SESSION['user'];
$adminName = trim((string)($admin['name'] ?? 'Admin')) ?: 'Admin';
$userName = $adminName;
$userInitial = strtoupper(substr($adminName, 0, 1));
$userRole = 'Administrator';

$search = trim((string)($_GET['search'] ?? ''));
$hotelId = max(0, (int)($_GET['hotel_id'] ?? 0));
$status = strtolower(trim((string)($_GET['status'] ?? '')));
$allowedStatuses = ['available', 'booked', 'occupied', 'maintenance', 'inactive'];
if (!in_array($status, $allowedStatuses, true)) $status = '';

try {
    $hotels = $pdo->query("SELECT id, name FROM hotels ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
    $where = [];
    $params = [];
    if ($search !== '') {
        $where[] = '(rm.room_number LIKE :search_room OR rm.room_type LIKE :search_type OR h.name LIKE :search_hotel)';
        foreach([':search_room',':search_type',':search_hotel'] as $key)$params[$key]='%'.$search.'%';
    }
    if ($hotelId > 0) { $where[] = 'rm.hotel_id = :hotel_id'; $params[':hotel_id'] = $hotelId; }
    if ($status !== '') { $where[] = 'LOWER(rm.status) = :status'; $params[':status'] = $status; }
    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $query = "SELECT rm.id, rm.hotel_id, rm.room_number, rm.room_type, rm.capacity, rm.price, rm.status, rm.image, rm.description, rm.created_at, h.name AS hotel_name FROM rooms rm LEFT JOIN hotels h ON h.id = rm.hotel_id {$whereSql} ORDER BY rm.id DESC";
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $statusRows = $pdo->query("SELECT LOWER(status) AS status, COUNT(*) AS total FROM rooms GROUP BY LOWER(status)")->fetchAll(PDO::FETCH_KEY_PAIR);
    $totalRooms = array_sum(array_map('intval', $statusRows));
    $availableRooms = (int)($statusRows['available'] ?? 0);
    $bookedRooms = (int)($statusRows['booked'] ?? 0) + (int)($statusRows['occupied'] ?? 0);
    $maintenanceRooms = (int)($statusRows['maintenance'] ?? 0);
} catch (Throwable $e) {
    $hotels = []; $rooms = [];
    $totalRooms = $availableRooms = $bookedRooms = $maintenanceRooms = 0;
    $pageError = 'Unable to load room data. Please verify your database tables and refresh.';
}

$notificationCount = $bookedRooms;
$pendingReservations = $bookedRooms;
$success = (string)($_GET['success'] ?? '');
$successMessages = ['created' => 'Room created successfully.', 'updated' => 'Room updated successfully.', 'deleted' => 'Room deleted successfully.'];
$statusMeta = ['available'=>['Available','available'], 'booked'=>['Booked','booked'], 'occupied'=>['Occupied','occupied'], 'maintenance'=>['Maintenance','maintenance'], 'inactive'=>['Inactive','inactive']];

ob_start();
?>
<section class="room-page">
 <div class="room-hero"><div><span class="room-eyebrow">HOTEL OPERATIONS</span><h1>Room Management</h1><p>Manage room availability, nightly rates, and hotel inventory in one place.</p></div><a href="room_create.php" class="add-room">＋ <span>Add Room</span></a></div>
 <?php if (!empty($pageError)): ?><div class="room-alert error">⚠ <?= ae($pageError) ?></div><?php endif; ?>
 <?php if (isset($successMessages[$success])): ?><div class="room-alert success">✓ <?= ae($successMessages[$success]) ?></div><?php endif; ?>
 <div class="room-metrics">
  <article class="room-metric indigo"><div class="metric-symbol">🛏️</div><span>Total Rooms</span><strong><?= number_format($totalRooms) ?></strong><small>Across all hotels</small></article>
  <article class="room-metric green"><div class="metric-symbol">✓</div><span>Available</span><strong><?= number_format($availableRooms) ?></strong><small>Ready to book</small></article>
  <article class="room-metric blue"><div class="metric-symbol">●</div><span>Booked</span><strong><?= number_format($bookedRooms) ?></strong><small>Booked or occupied</small></article>
  <article class="room-metric red"><div class="metric-symbol">⚒</div><span>Maintenance</span><strong><?= number_format($maintenanceRooms) ?></strong><small>Needs attention</small></article>
 </div>
 <article class="room-panel">
  <div class="room-panel-head"><div><span class="room-eyebrow dark">ROOM INVENTORY</span><h2>All Rooms <em><?= number_format(count($rooms)) ?> shown</em></h2></div><span class="room-live"><i></i> Live overview</span></div>
  <form method="get" class="room-filters">
   <label class="room-search"><span>⌕</span><input name="search" value="<?= ae($search) ?>" placeholder="Search room number, type, or hotel"></label>
   <select name="hotel_id" aria-label="Filter by hotel"><option value="0">All Hotels</option><?php foreach ($hotels as $hotel): ?><option value="<?= (int)$hotel['id'] ?>" <?= $hotelId === (int)$hotel['id'] ? 'selected' : '' ?>><?= ae($hotel['name']) ?></option><?php endforeach; ?></select>
   <select name="status" aria-label="Filter by status"><option value="">All Status</option><?php foreach ($statusMeta as $key => [$label]): ?><option value="<?= ae($key) ?>" <?= $status === $key ? 'selected' : '' ?>><?= ae($label) ?></option><?php endforeach; ?></select>
   <button type="submit" class="filter-button">Filter</button><?php if ($search !== '' || $hotelId > 0 || $status !== ''): ?><a class="reset-button" href="rooms.php">Reset</a><?php endif; ?>
  </form>
  <div class="room-table-wrap"><table class="room-table"><thead><tr><th>Room</th><th>Hotel</th><th>Type</th><th>Capacity</th><th>Price</th><th>Status</th><th class="table-actions">Actions</th></tr></thead><tbody>
   <?php if (!$rooms): ?><tr><td colspan="7" class="room-empty"><span>🛏️</span><b>No rooms found</b><p>Try changing your filters or add a new room.</p><a href="room_create.php">＋ Add Room</a></td></tr><?php endif; ?>
   <?php foreach ($rooms as $room): ?><?php $roomStatus = strtolower((string)($room['status'] ?? 'available')); [$statusLabel, $statusClass] = $statusMeta[$roomStatus] ?? [ucfirst($roomStatus), 'inactive']; $roomNumber = (string)($room['room_number'] ?? '—'); $roomInitial = strtoupper(substr($roomNumber, 0, 1)); ?>
   <tr><td><div class="room-cell"><div class="room-photo <?= ae($statusClass) ?>"><?php if(!empty($room['image'])):?><img src="<?=ae(preg_match('~^https?://~i',$room['image'])?$room['image']:'../uploads/'.wbMediaPath($room['image'],'rooms'))?>" alt="Room photo" style="width:100%;height:100%;object-fit:cover;border-radius:12px"><?php else:?><span><?= ae($roomInitial) ?></span><?php endif;?></div><div><b>Room <?= ae($roomNumber) ?></b><small>#<?= (int)$room['id'] ?> · Added <?= !empty($room['created_at']) ? ae(date('d M Y', strtotime((string)$room['created_at']))) : 'recently' ?></small></div></div></td><td><b class="hotel-name">🏨 <?= ae($room['hotel_name'] ?? 'Unassigned') ?></b></td><td><span class="type-chip"><?= ae($room['room_type'] ?: 'Standard') ?></span></td><td><span class="capacity">♙ <?= max(1, (int)($room['capacity'] ?? 1)) ?> guests</span></td><td><b class="price">$<?= number_format((float)($room['price'] ?? 0), 2) ?></b><small class="per-night">per night</small></td><td><span class="room-status <?= ae($statusClass) ?>"><i></i><?= ae($statusLabel) ?></span></td><td class="table-actions"><div class="actions"><a href="room_view.php?id=<?= (int)$room['id'] ?>" title="View room">⌕</a><a href="room_edit.php?id=<?= (int)$room['id'] ?>" title="Edit room">✎</a><a class="delete" href="room_delete.php?id=<?= (int)$room['id'] ?>" title="Delete room" onclick="return confirm('Delete Room <?= ae($roomNumber) ?>?');">⌫</a></div></td></tr>
   <?php endforeach; ?>
  </tbody></table></div>
 </article>
</section>
<style>
.room-page{max-width:1680px;margin:auto;padding:32px}.room-hero{min-height:176px;display:flex;align-items:center;justify-content:space-between;gap:22px;padding:31px 34px;border-radius:24px;color:#fff;background:radial-gradient(circle at 84% 18%,rgba(167,139,250,.8),transparent 21%),radial-gradient(circle at 73% 100%,rgba(59,130,246,.46),transparent 25%),linear-gradient(118deg,#10182e,#253e7a);box-shadow:0 20px 43px rgba(30,41,59,.15)}.room-eyebrow{display:block;color:#c4b5fd;font-size:10px;font-weight:800;letter-spacing:.15em}.room-eyebrow.dark{color:#64748b}.room-hero h1{margin:9px 0 8px;font-size:31px;letter-spacing:-.035em}.room-hero p{margin:0;color:#dbeafe;font-size:13px}.add-room{display:flex;align-items:center;gap:7px;padding:13px 18px;border-radius:12px;background:#fff;color:#172554;font-size:13px;font-weight:850;box-shadow:0 8px 22px rgba(15,23,42,.18);white-space:nowrap}.room-alert{margin-top:18px;padding:13px 16px;border-radius:12px;font-size:13px;font-weight:700}.room-alert.success{background:#ecfdf5;color:#047857}.room-alert.error{background:#fef2f2;color:#b91c1c}.room-metrics{display:grid;grid-template-columns:repeat(4,1fr);gap:17px;margin:23px 0}.room-metric{position:relative;overflow:hidden;padding:21px;border:1px solid var(--border);border-radius:18px;background:var(--card);box-shadow:0 8px 30px rgba(15,23,42,.04)}.room-metric:after{content:"";position:absolute;right:-23px;bottom:-31px;width:103px;height:103px;border-radius:50%;background:currentColor;opacity:.06}.room-metric.indigo{color:#4f46e5}.room-metric.green{color:#059669}.room-metric.blue{color:#2563eb}.room-metric.red{color:#dc2626}.metric-symbol{display:grid;place-items:center;width:37px;height:37px;border-radius:11px;background:currentColor;color:#fff;font-size:17px}.room-metric span,.room-metric small{display:block;color:var(--text2);font-size:12px}.room-metric span{margin-top:14px}.room-metric strong{display:block;margin:5px 0;font-size:27px;color:var(--text);letter-spacing:-.04em}.room-metric small{color:var(--muted);font-size:10px}.room-panel{padding:23px;border:1px solid var(--border);border-radius:18px;background:var(--card);box-shadow:0 8px 30px rgba(15,23,42,.04)}.room-panel-head{display:flex;justify-content:space-between;align-items:flex-start;gap:14px}.room-panel-head h2{margin:6px 0 21px;font-size:19px}.room-panel-head h2 em{margin-left:7px;color:var(--muted);font-style:normal;font-size:11px;font-weight:600}.room-live{padding:6px 9px;border-radius:100px;background:#ecfdf5;color:#047857;font-size:10px;font-weight:800}.room-live i,.room-status i{display:inline-block;width:6px;height:6px;margin-right:5px;border-radius:50%;background:currentColor}.room-filters{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:21px}.room-search{display:flex;align-items:center;gap:7px;flex:1;min-width:245px;height:43px;padding:0 12px;border:1px solid var(--border);border-radius:11px;color:var(--muted);background:var(--bg)}.room-search span{font-size:21px;line-height:1}.room-search input{width:100%;border:0;outline:0;background:transparent;color:var(--text);font-size:12px}.room-filters select,.filter-button,.reset-button{height:43px;border-radius:11px;font-size:12px;font-weight:700}.room-filters select{min-width:160px;padding:0 12px;border:1px solid var(--border);background:var(--card);color:var(--text);outline:0}.filter-button{padding:0 15px;border:0;background:#1e293b;color:#fff}.reset-button{display:grid;place-items:center;padding:0 13px;background:#f1f5f9;color:#475569}.room-table-wrap{margin:0 -23px -23px;overflow:auto;border-radius:0 0 18px 18px}.room-table{width:100%;min-width:980px;border-collapse:collapse}.room-table th{padding:12px 23px;background:#f8fafc;color:var(--muted);text-align:left;font-size:10px;font-weight:800;letter-spacing:.075em;text-transform:uppercase}.dark .room-table th{background:#0c1425}.room-table td{padding:14px 23px;border-top:1px solid var(--border);font-size:12px;vertical-align:middle}.room-table tr:hover td{background:rgba(99,102,241,.025)}.room-cell{display:flex;align-items:center;gap:11px}.room-photo{width:43px;height:43px;flex:0 0 43px;display:grid;place-items:center;border-radius:12px;color:#fff;font-size:17px;font-weight:850;background:linear-gradient(145deg,#818cf8,#4f46e5);box-shadow:inset 0 -10px 16px rgba(30,41,59,.16)}.room-photo.booked,.room-photo.occupied{background:linear-gradient(145deg,#60a5fa,#2563eb)}.room-photo.maintenance{background:linear-gradient(145deg,#fb7185,#dc2626)}.room-photo.inactive{background:linear-gradient(145deg,#94a3b8,#64748b)}.room-cell b,.room-cell small,.per-night{display:block}.room-cell b,.hotel-name,.price{font-size:12px}.room-cell small,.per-night{margin-top:4px;color:var(--muted);font-size:10px}.type-chip{display:inline-block;padding:5px 9px;border-radius:7px;background:#eef2ff;color:#4338ca;font-size:10px;font-weight:800}.capacity{color:var(--text2);font-size:11px}.room-status{display:inline-flex;align-items:center;padding:6px 9px;border-radius:100px;background:#f1f5f9;color:#475569;font-size:10px;font-weight:800}.room-status.available{background:#ecfdf5;color:#047857}.room-status.booked{background:#eff6ff;color:#1d4ed8}.room-status.occupied{background:#fff7ed;color:#c2410c}.room-status.maintenance{background:#fef2f2;color:#b91c1c}.table-actions{text-align:right}.actions{display:flex;justify-content:flex-end;gap:6px}.actions a{display:grid;place-items:center;width:31px;height:31px;border:1px solid var(--border);border-radius:8px;color:#475569;background:var(--card);font-size:17px;line-height:1}.actions a:hover{border-color:#818cf8;background:#eef2ff;color:#4338ca}.actions a.delete:hover{border-color:#fca5a5;background:#fef2f2;color:#dc2626}.room-empty{padding:54px!important;text-align:center;color:var(--muted)}.room-empty span,.room-empty b{display:block}.room-empty span{font-size:38px}.room-empty b{margin:9px 0 3px;color:var(--text);font-size:15px}.room-empty p{margin:0 0 15px;font-size:12px}.room-empty a{display:inline-block;padding:10px 13px;border-radius:9px;background:#1e293b;color:#fff;font-size:11px;font-weight:800}@media(max-width:1050px){.room-metrics{grid-template-columns:repeat(2,1fr)}}@media(max-width:650px){.room-page{padding:17px}.room-hero{min-height:0;padding:25px;align-items:flex-start;flex-direction:column}.room-hero h1{font-size:26px}.add-room{width:100%;justify-content:center}.room-metrics{grid-template-columns:1fr;gap:11px;margin:17px 0}.room-metric{padding:17px}.room-metric span{margin-top:8px}.room-panel{padding:17px}.room-panel-head h2{margin-bottom:17px}.room-live{display:none}.room-filters{gap:8px}.room-filters select{flex:1;min-width:calc(50% - 4px)}.room-search{flex-basis:100%}.filter-button,.reset-button{flex:1}.room-table-wrap{margin:0 -17px -17px}.room-table th,.room-table td{padding-left:17px;padding-right:17px}}
</style>
<?php
$pageContent = ob_get_clean();
require dirname(__DIR__) . '/includes/header-sidebar.php';
