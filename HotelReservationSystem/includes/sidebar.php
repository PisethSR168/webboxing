<?php $adminPage = basename($_SERVER['PHP_SELF'] ?? ''); ?>
<link rel="stylesheet" href="../assets/css/admin-overrides.css">
<link rel="stylesheet" href="../assets/css/admin-module-polish.css">
<aside class="admin-sidebar">
  <div class="admin-brand"><i>🏨</i><div><b>We Booking</b><small>MANAGEMENT SYSTEM</small></div></div>
  <nav class="admin-nav">
    <span class="admin-nav-label">OVERVIEW</span>
    <a class="<?= $adminPage==='dashboard.php'?'active':'' ?>" href="dashboard.php"><span>▦</span>Dashboard</a>
    <span class="admin-nav-label">OPERATIONS</span>
    <a class="<?= $adminPage==='hotels.php'?'active':'' ?>" href="hotels.php"><span>🏨</span>Hotels</a>
    <a class="<?= $adminPage==='rooms.php'?'active':'' ?>" href="rooms.php"><span>🛏</span>Rooms</a>
    <a class="<?= $adminPage==='reservations.php'?'active':'' ?>" href="reservations.php"><span>📅</span>Reservations</a>
    <a class="<?= $adminPage==='payments.php'?'active':'' ?>" href="payments.php"><span>💳</span>Payments</a>
    <span class="admin-nav-label">TEAM</span>
    <a class="<?= $adminPage==='managers.php'?'active':'' ?>" href="managers.php"><span>👔</span>Managers</a>
    <a class="<?= $adminPage==='staff.php'?'active':'' ?>" href="staff.php"><span>👥</span>Staff</a>
    <a class="<?= $adminPage==='users.php'?'active':'' ?>" href="users.php"><span>◎</span>Users</a>
    <span class="admin-nav-label">INSIGHTS</span>
    <a class="<?= $adminPage==='reports.php'?'active':'' ?>" href="reports.php"><span>↗</span>Reports</a>
    <a class="logout" href="../auth/logout.php"><span>↪</span>Logout</a>
  </nav>
</aside>
