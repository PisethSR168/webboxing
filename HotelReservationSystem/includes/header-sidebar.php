<?php
/*
|--------------------------------------------------------------------------
| WE BOOKING - PREMIUM HEADER + SIDEBAR
|--------------------------------------------------------------------------
*/

declare(strict_types=1);

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

$currentPage = basename($_SERVER['PHP_SELF'] ?? '');

$notificationCount   = (int)($notificationCount ?? 0);
$pendingReservations = (int)($pendingReservations ?? 0);
$maintenanceRooms    = (int)($maintenanceRooms ?? 0);

$userInitial = $userInitial ?? 'A';
$userName    = $userName ?? 'Admin';
$userRole    = $userRole ?? 'Admin';
?>

<!-- Lucide Icons -->
<script src="https://unpkg.com/lucide@latest"></script>

<link rel="stylesheet" href="../assets/css/admin-module-polish.css">
<link rel="stylesheet" href="../assets/css/admin-premium.css">

<style>
:root {
    --primary: #4f46e5;
    --primary-dark: #3730a3;
    --secondary: #7c3aed;

    --success: #16a34a;
    --warning: #d97706;
    --danger: #dc2626;

    --bg: #f6f7fb;
    --card: #ffffff;

    --text: #111827;
    --text2: #475569;
    --muted: #94a3b8;

    --border: #e7eaf0;

    --sidebar: #101827;
    --sidebar2: #172554;

    --sidebar-width: 270px;

    --shadow: 0 10px 35px rgba(15, 23, 42, .06);
    --radius: 18px;
}

* {
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
}

body {
    margin: 0;
    background: var(--bg);
    color: var(--text);
    font-family: Inter, system-ui, -apple-system,
        BlinkMacSystemFont, "Segoe UI", sans-serif;
}

button,
input {
    font-family: inherit;
}

button {
    cursor: pointer;
}

a {
    color: inherit;
    text-decoration: none;
}

/* DARK MODE */

body.dark {
    --bg: #0f172a;
    --card: #111827;
    --text: #f8fafc;
    --text2: #cbd5e1;
    --muted: #64748b;
    --border: #263244;
}

/* APP */

.app {
    min-height: 100vh;
    display: flex;
}

/* SIDEBAR */

.sidebar {
    position: fixed;
    inset: 0 auto 0 0;

    width: var(--sidebar-width);
    height: 100vh;

    display: flex;
    flex-direction: column;

    background: linear-gradient(180deg,
            var(--sidebar),
            var(--sidebar2));

    color: #fff;
    z-index: 2000;
    overflow: hidden;

    transition: transform .3s ease, width .3s ease;

    box-shadow: 10px 0 40px rgba(15, 23, 42, .12);
}

/* LOGO */

.logo {
    height: 82px;
    display: flex;
    align-items: center;
    padding: 0 22px;

    border-bottom: 1px solid rgba(255, 255, 255, .08);
    flex-shrink: 0;
}

.logo-icon {
    width: 44px;
    height: 44px;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 13px;
    overflow: hidden;

    background: linear-gradient(135deg, #6366f1, #8b5cf6);

    box-shadow: 0 10px 25px rgba(99, 102, 241, .35);
}

.logo-icon img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.logo-text {
    margin-left: 12px;
}

.logo-text strong {
    display: block;
    font-size: 19px;
    font-weight: 800;
}

.logo-text small {
    display: block;
    margin-top: 2px;
    color: #94a3b8;
    font-size: 10px;
}

/* SIDEBAR MENU */

.sidebar-menu {
    flex: 1;
    padding: 20px 13px;
    overflow-y: auto;
}

.menu-title {
    padding: 12px 13px 8px;

    color: #64748b;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.4px;
}

.menu-item {
    width: 100%;

    display: flex;
    align-items: center;
    gap: 12px;

    padding: 12px 14px;
    margin-bottom: 4px;

    border-radius: 11px;

    color: #cbd5e1;
    font-size: 13px;

    transition: background .2s, transform .2s, color .2s;
}

.menu-icon {
    width: 22px;
    height: 22px;

    display: inline-flex;
    align-items: center;
    justify-content: center;

    flex-shrink: 0;
}

.menu-icon svg {
    width: 19px;
    height: 19px;
    stroke-width: 1.8;
    transition: transform .2s;
}

.menu-item:hover {
    color: white;
    background: rgba(255, 255, 255, .08);
    transform: translateX(3px);
}

.menu-item:hover .menu-icon svg {
    transform: scale(1.12);
}

.menu-item.active {
    color: white;

    background: linear-gradient(135deg,
            #4f46e5,
            #6366f1);

    box-shadow: 0 8px 24px rgba(79, 70, 229, .30);
}

.menu-item.active .menu-icon svg {
    stroke-width: 2.3;
}

/* SIDEBAR BOTTOM */

.sidebar-bottom {
    padding: 14px;
    border-top: 1px solid rgba(255, 255, 255, .08);
}

.logout {
    color: #fca5a5;
}

.logout:hover {
    color: #fecaca;
    background: rgba(239, 68, 68, .12);
}

/* MAIN */

.main {
    width: calc(100% - var(--sidebar-width));
    min-height: 100vh;
    margin-left: var(--sidebar-width);

    transition: width .3s, margin-left .3s;
}

/* HEADER */

.top-header {
    height: 82px;

    position: sticky;
    top: 0;
    z-index: 1000;

    display: flex;
    align-items: center;
    justify-content: space-between;

    padding: 0 clamp(16px, 3vw, 35px);

    background: rgba(255, 255, 255, .92);
    border-bottom: 1px solid var(--border);
    backdrop-filter: blur(14px);
}

.dark .top-header {
    background: rgba(17, 24, 39, .92);
}

.header-left {
    display: flex;
    align-items: center;
    gap: 13px;
}

.mobile-menu {
    width: 42px;
    height: 42px;

    display: none;
    align-items: center;
    justify-content: center;

    border: 0;
    border-radius: 11px;

    background: #f1f5f9;
    color: #334155;
}

.mobile-menu svg {
    width: 21px;
}

.dark .mobile-menu {
    background: #1f2937;
    color: white;
}

.header-title strong {
    display: block;
    font-size: 15px;
}

.header-title small {
    display: block;
    margin-top: 2px;
    color: var(--muted);
    font-size: 11px;
}

.header-right {
    display: flex;
    align-items: center;
    gap: 10px;
}

/* HEADER BUTTON */

.header-btn {
    width: 40px;
    height: 40px;

    display: flex;
    align-items: center;
    justify-content: center;

    position: relative;

    border: 1px solid var(--border);
    border-radius: 11px;

    background: var(--card);
    color: var(--text2);

    transition: .2s;
}

.header-btn svg {
    width: 18px;
    height: 18px;
    stroke-width: 1.8;
}

.header-btn:hover {
    color: var(--primary);
    border-color: rgba(79, 70, 229, .3);
    transform: translateY(-2px);
}

/* DROPDOWNS */

.notification-wrapper,
.profile-wrapper {
    position: relative;
}

.notification-dot {
    position: absolute;
    width: 8px;
    height: 8px;
    top: 7px;
    right: 7px;

    border: 2px solid var(--card);
    border-radius: 50%;
    background: #ef4444;
}

.dropdown {
    position: absolute;
    top: 50px;
    right: 0;

    width: 300px;
    padding: 10px;

    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 15px;

    box-shadow: 0 20px 50px rgba(15, 23, 42, .15);

    opacity: 0;
    visibility: hidden;
    transform: translateY(-8px);

    transition: .2s;
    z-index: 3000;
}

.dropdown.show {
    opacity: 1;
    visibility: visible;
    transform: translateY(0);
}

.dropdown-header {
    display: flex;
    align-items: center;
    justify-content: space-between;

    padding: 10px;
    border-bottom: 1px solid var(--border);
}

.dropdown-header strong {
    font-size: 13px;
}

.dropdown-header small {
    color: var(--muted);
    font-size: 10px;
}

.notification-item {
    display: flex;
    gap: 10px;
    padding: 12px 9px;
    margin-top: 4px;
    border-radius: 10px;
}

.notification-item:hover {
    background: rgba(100, 116, 139, .08);
}

.notification-icon {
    width: 34px;
    height: 34px;

    flex-shrink: 0;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 9px;
    background: #eef2ff;
    color: var(--primary);
}

.notification-icon svg {
    width: 17px;
}

.notification-item strong {
    display: block;
    font-size: 11px;
}

.notification-item small {
    display: block;
    margin-top: 3px;
    color: var(--muted);
    font-size: 9px;
}

.empty-state {
    padding: 30px 10px;
    text-align: center;
    color: var(--muted);
}

.empty-state svg {
    width: 28px;
    margin-bottom: 7px;
}

.empty-state strong {
    display: block;
    color: var(--text2);
    font-size: 11px;
}

/* PROFILE */

.profile {
    display: flex;
    align-items: center;
    gap: 9px;

    padding: 4px;
    border-radius: 12px;
    cursor: pointer;
}

.profile:hover {
    background: rgba(100, 116, 139, .07);
}

.profile-avatar {
    width: 40px;
    height: 40px;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 50%;

    background: linear-gradient(135deg, #4f46e5, #8b5cf6);
    color: white;

    font-size: 14px;
    font-weight: 800;
}

.profile-info strong {
    display: block;
    font-size: 12px;
}

.profile-info small {
    display: block;
    margin-top: 2px;
    color: var(--muted);
    font-size: 9px;
}

.profile-arrow {
    color: var(--muted);
}

.profile-arrow svg {
    width: 14px;
}

.profile-menu {
    width: 210px;
}

.profile-menu a,
.profile-menu button {
    width: 100%;

    display: flex;
    align-items: center;
    gap: 9px;

    padding: 10px;

    border: 0;
    background: transparent;
    color: var(--text2);

    border-radius: 9px;
    font-size: 11px;
    text-align: left;
}

.profile-menu svg {
    width: 16px;
    height: 16px;
}

.profile-menu a:hover,
.profile-menu button:hover {
    background: rgba(100, 116, 139, .08);
}

/* MOBILE BOTTOM NAV */

.mobile-bottom-nav {
    display: none;

    position: fixed;
    left: 0;
    right: 0;
    bottom: 0;

    height: 65px;

    grid-template-columns: repeat(5, 1fr);

    background: rgba(255, 255, 255, .95);
    border-top: 1px solid var(--border);
    backdrop-filter: blur(15px);

    z-index: 1500;
}

.dark .mobile-bottom-nav {
    background: rgba(17, 24, 39, .96);
}

.mobile-bottom-nav a {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 4px;

    color: var(--muted);
    font-size: 8px;
}

.mobile-bottom-nav a svg {
    width: 19px;
    height: 19px;
}

.mobile-bottom-nav a.active {
    color: var(--primary);
    font-weight: 800;
}

/* OVERLAY */

.sidebar-overlay {
    display: none;
    position: fixed;
    inset: 0;

    background: rgba(15, 23, 42, .45);
    z-index: 1900;
}

.sidebar-overlay.show {
    display: block;
}

/* SEARCH */

.search-overlay {
    position: fixed;
    inset: 0;

    display: flex;
    align-items: flex-start;
    justify-content: center;

    padding-top: clamp(70px, 12vh, 130px);

    background: rgba(15, 23, 42, .55);
    backdrop-filter: blur(5px);

    opacity: 0;
    visibility: hidden;
    transition: .2s;

    z-index: 4500;
}

.search-overlay.show {
    opacity: 1;
    visibility: visible;
}

.search-box {
    width: min(700px, calc(100% - 30px));
    overflow: hidden;

    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 18px;

    box-shadow: 0 30px 80px rgba(0, 0, 0, .25);
}

.search-input-wrapper {
    display: flex;
    align-items: center;
    gap: 10px;

    padding: 15px 18px;
    border-bottom: 1px solid var(--border);
}

.search-input-wrapper>svg {
    width: 19px;
    color: var(--muted);
}

.search-input {
    flex: 1;
    min-width: 0;

    border: 0;
    outline: 0;

    background: transparent;
    color: var(--text);

    font-size: 15px;
}

.search-results {
    max-height: 400px;
    padding: 10px;
    overflow-y: auto;
}

.search-result {
    display: flex;
    align-items: center;
    gap: 12px;

    padding: 12px;
    border-radius: 11px;
}

.search-result:hover {
    background: rgba(100, 116, 139, .08);
}

.search-result-icon {
    width: 38px;
    height: 38px;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 10px;
    background: #eef2ff;
    color: var(--primary);
}

.search-result-icon svg {
    width: 19px;
}

.search-result strong {
    display: block;
    font-size: 11px;
}

.search-result small {
    display: block;
    margin-top: 2px;
    color: var(--muted);
    font-size: 9px;
}

/* TOAST */

.toast {
    position: fixed;
    right: 22px;
    bottom: 22px;

    min-width: 230px;
    max-width: 330px;

    display: flex;
    align-items: center;
    gap: 9px;

    padding: 12px 15px;

    background: #111827;
    color: white;
    border-radius: 11px;

    box-shadow: 0 15px 40px rgba(0, 0, 0, .2);

    z-index: 5000;

    transform: translateY(120px);
    opacity: 0;

    transition: .3s;
}

.toast.show {
    transform: translateY(0);
    opacity: 1;
}

.toast-icon {
    width: 27px;
    height: 27px;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 8px;
    background: rgba(255, 255, 255, .12);
}

.toast-icon svg {
    width: 16px;
}

/* SCROLLBAR */

::-webkit-scrollbar {
    width: 7px;
    height: 7px;
}

::-webkit-scrollbar-track {
    background: transparent;
}

::-webkit-scrollbar-thumb {
    background: #cbd5e1;
    border-radius: 10px;
}

.dark ::-webkit-scrollbar-thumb {
    background: #334155;
}

/* RESPONSIVE */

@media(max-width:950px) {
    .sidebar {
        transform: translateX(-100%);
    }

    .sidebar.open {
        transform: translateX(0);
    }

    .main {
        width: 100%;
        margin-left: 0;
    }

    .mobile-menu {
        display: flex;
    }

    .mobile-bottom-nav {
        display: grid;
    }
}

@media(max-width:650px) {
    .top-header {
        height: 70px;
    }

    .header-title {
        display: none;
    }

    .header-right {
        gap: 6px;
    }

    .profile-info,
    .profile-arrow {
        display: none;
    }

    .toast {
        left: 15px;
        right: 15px;
        bottom: 75px;
        max-width: none;
    }
}

@media(prefers-reduced-motion:reduce) {

    *,
    *::before,
    *::after {
        animation-duration: .01ms !important;
        transition-duration: .01ms !important;
        scroll-behavior: auto !important;
    }
}
</style>

<div class="app">

    <!-- SIDEBAR -->

    <aside class="sidebar" id="sidebar">

        <div class="logo">

            <div class="logo-icon">
                <img src="../assets/images/we-booking-logo.jpg" alt="We Booking Logo"
                    onerror="this.style.display='none'">
            </div>

            <div class="logo-text">
                <strong>We Booking</strong>
                <small>Management System</small>
            </div>

        </div>

        <nav class="sidebar-menu">

            <div class="menu-title">MAIN MENU</div>

            <a href="dashboard.php" class="menu-item <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
                <span class="menu-icon"><i data-lucide="layout-dashboard"></i></span>
                <span>Dashboard</span>
            </a>

            <a href="hotels.php" class="menu-item <?= $currentPage === 'hotels.php' ? 'active' : '' ?>">
                <span class="menu-icon"><i data-lucide="hotel"></i></span>
                <span>Hotels</span>
            </a>

            <a href="rooms.php" class="menu-item <?= $currentPage === 'rooms.php' ? 'active' : '' ?>">
                <span class="menu-icon"><i data-lucide="bed-double"></i></span>
                <span>Rooms</span>
            </a>

            <a href="reservations.php" class="menu-item <?= $currentPage === 'reservations.php' ? 'active' : '' ?>">
                <span class="menu-icon"><i data-lucide="calendar-check"></i></span>
                <span>Reservations</span>
            </a>

            <a href="payments.php" class="menu-item <?= $currentPage === 'payments.php' ? 'active' : '' ?>">
                <span class="menu-icon"><i data-lucide="credit-card"></i></span>
                <span>Payments</span>
            </a>

            <div class="menu-title">MANAGEMENT</div>

            <a href="managers.php" class="menu-item <?= $currentPage === 'managers.php' ? 'active' : '' ?>">
                <span class="menu-icon"><i data-lucide="user-cog"></i></span>
                <span>Managers</span>
            </a>

            <a href="staff.php" class="menu-item <?= $currentPage === 'staff.php' ? 'active' : '' ?>">
                <span class="menu-icon"><i data-lucide="users"></i></span>
                <span>Staff</span>
            </a>

            <a href="users.php" class="menu-item <?= $currentPage === 'users.php' ? 'active' : '' ?>">
                <span class="menu-icon"><i data-lucide="users-round"></i></span>
                <span>Users</span>
            </a>

            <div class="menu-title">REPORTS</div>

            <a href="reports.php" class="menu-item <?= $currentPage === 'reports.php' ? 'active' : '' ?>">
                <span class="menu-icon"><i data-lucide="chart-no-axes-combined"></i></span>
                <span>Reports</span>
            </a>

        </nav>

        <div class="sidebar-bottom">

            <a href="../auth/logout.php" class="menu-item logout" onclick="return confirmLogout(event)">

                <span class="menu-icon"><i data-lucide="log-out"></i></span>
                <span>Logout</span>

            </a>

        </div>

    </aside>

    <!-- SIDEBAR OVERLAY -->

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()">
    </div>

    <!-- MAIN -->

    <main class="main">

        <!-- HEADER -->

        <header class="top-header">

            <div class="header-left">

                <button class="mobile-menu" type="button" onclick="toggleSidebar()" aria-label="Open menu">
                    <i data-lucide="menu"></i>
                </button>

                <div class="header-title">
                    <strong>Admin Dashboard</strong>
                    <small>Hotel Management System</small>
                </div>

            </div>

            <div class="header-right">

                <!-- SEARCH -->

                <button class="header-btn" type="button" onclick="openSearch()" title="Search">
                    <i data-lucide="search"></i>
                </button>

                <!-- DARK MODE -->

                <button class="header-btn" type="button" onclick="toggleDarkMode()" id="themeButton" title="Dark mode">
                    <i data-lucide="moon"></i>
                </button>

                <!-- FULLSCREEN -->

                <button class="header-btn" type="button" onclick="toggleFullscreen()" title="Fullscreen">
                    <i data-lucide="maximize"></i>
                </button>

                <!-- NOTIFICATION -->

                <div class="notification-wrapper">

                    <button class="header-btn" type="button" onclick="toggleNotifications()" title="Notifications"
                        aria-label="Notifications">

                        <i data-lucide="bell"></i>

                        <?php if ($notificationCount > 0): ?>
                        <span class="notification-dot"></span>
                        <?php endif; ?>

                    </button>

                    <div class="dropdown" id="notificationDropdown">

                        <div class="dropdown-header">
                            <strong>Notifications</strong>
                            <small><?= number_format($notificationCount) ?></small>
                        </div>

                        <?php if ($pendingReservations > 0): ?>

                        <div class="notification-item">

                            <div class="notification-icon">
                                <i data-lucide="calendar-clock"></i>
                            </div>

                            <div>
                                <strong>Pending reservations</strong>
                                <small>
                                    <?= number_format($pendingReservations) ?>
                                    reservation(s) waiting
                                </small>
                            </div>

                        </div>

                        <?php endif; ?>

                        <?php if ($maintenanceRooms > 0): ?>

                        <div class="notification-item">

                            <div class="notification-icon">
                                <i data-lucide="wrench"></i>
                            </div>

                            <div>
                                <strong>Rooms maintenance</strong>
                                <small>
                                    <?= number_format($maintenanceRooms) ?>
                                    room(s) need attention
                                </small>
                            </div>

                        </div>

                        <?php endif; ?>

                        <?php if ($notificationCount === 0): ?>

                        <div class="empty-state">
                            <i data-lucide="bell-off"></i>
                            <strong>No new notifications</strong>
                        </div>

                        <?php endif; ?>

                    </div>

                </div>

                <!-- PROFILE -->

                <div class="profile-wrapper">

                    <div class="profile" onclick="toggleProfile()" role="button" tabindex="0"
                        onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();toggleProfile();}">

                        <div class="profile-avatar">
                            <?= e($userInitial) ?>
                        </div>

                        <div class="profile-info">
                            <strong><?= e($userName) ?></strong>
                            <small><?= e($userRole) ?></small>
                        </div>

                        <span class="profile-arrow">
                            <i data-lucide="chevron-down"></i>
                        </span>

                    </div>

                    <div class="dropdown profile-menu" id="profileDropdown">

                        <a href="users.php">
                            <i data-lucide="user-round"></i>
                            <span>User Management</span>
                        </a>

                        <a href="reports.php">
                            <i data-lucide="chart-bar"></i>
                            <span>System Reports</span>
                        </a>

                        <button type="button" onclick="toggleDarkMode()">
                            <i data-lucide="moon"></i>
                            <span>Dark Mode</span>
                        </button>

                        <a href="../auth/logout.php" onclick="return confirmLogout(event)">
                            <i data-lucide="log-out"></i>
                            <span>Logout</span>
                        </a>

                    </div>

                </div>

            </div>

        </header>

        <!-- PAGE CONTENT -->

        <?= $pageContent ?? '' ?>

    </main>

</div>

<!-- MOBILE BOTTOM NAV -->

<nav class="mobile-bottom-nav">

    <a href="dashboard.php" class="<?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
        <i data-lucide="layout-dashboard"></i>
        Dashboard
    </a>

    <a href="hotels.php" class="<?= $currentPage === 'hotels.php' ? 'active' : '' ?>">
        <i data-lucide="hotel"></i>
        Hotels
    </a>

    <a href="rooms.php" class="<?= $currentPage === 'rooms.php' ? 'active' : '' ?>">
        <i data-lucide="bed-double"></i>
        Rooms
    </a>

    <a href="reservations.php" class="<?= $currentPage === 'reservations.php' ? 'active' : '' ?>">
        <i data-lucide="calendar-check"></i>
        Booking
    </a>

    <a href="users.php" class="<?= $currentPage === 'users.php' ? 'active' : '' ?>">
        <i data-lucide="users-round"></i>
        Users
    </a>

</nav>

<!-- SEARCH -->

<div class="search-overlay" id="searchOverlay" onclick="closeSearchOutside(event)">

    <div class="search-box">

        <div class="search-input-wrapper">

            <i data-lucide="search"></i>

            <input type="text" id="globalSearch" class="search-input"
                placeholder="Search hotels, rooms, reservations, users..." autocomplete="off">

            <button type="button" class="header-btn" onclick="closeSearch()" aria-label="Close search">
                <i data-lucide="x"></i>
            </button>

        </div>

        <div class="search-results" id="searchResults">

            <a href="hotels.php" class="search-result" data-search="hotel hotels manage hotel">

                <div class="search-result-icon">
                    <i data-lucide="hotel"></i>
                </div>

                <div>
                    <strong>Hotels</strong>
                    <small>Manage hotels</small>
                </div>

            </a>

            <a href="rooms.php" class="search-result" data-search="room rooms manage room">

                <div class="search-result-icon">
                    <i data-lucide="bed-double"></i>
                </div>

                <div>
                    <strong>Rooms</strong>
                    <small>Manage rooms and availability</small>
                </div>

            </a>

            <a href="reservations.php" class="search-result" data-search="reservation reservations booking bookings">

                <div class="search-result-icon">
                    <i data-lucide="calendar-check"></i>
                </div>

                <div>
                    <strong>Reservations</strong>
                    <small>Manage bookings</small>
                </div>

            </a>

            <a href="payments.php" class="search-result" data-search="payment payments money revenue">

                <div class="search-result-icon">
                    <i data-lucide="credit-card"></i>
                </div>

                <div>
                    <strong>Payments</strong>
                    <small>Payment and revenue management</small>
                </div>

            </a>

            <a href="managers.php" class="search-result" data-search="manager managers">

                <div class="search-result-icon">
                    <i data-lucide="user-cog"></i>
                </div>

                <div>
                    <strong>Managers</strong>
                    <small>Manage hotel managers</small>
                </div>

            </a>

            <a href="staff.php" class="search-result" data-search="staff employees employee">

                <div class="search-result-icon">
                    <i data-lucide="users"></i>
                </div>

                <div>
                    <strong>Staff</strong>
                    <small>Manage hotel staff</small>
                </div>

            </a>

            <a href="users.php" class="search-result" data-search="user users account accounts">

                <div class="search-result-icon">
                    <i data-lucide="users-round"></i>
                </div>

                <div>
                    <strong>Users</strong>
                    <small>Manage system users</small>
                </div>

            </a>

            <a href="reports.php" class="search-result" data-search="report reports analytics statistics">

                <div class="search-result-icon">
                    <i data-lucide="chart-no-axes-combined"></i>
                </div>

                <div>
                    <strong>Reports</strong>
                    <small>Analytics and reports</small>
                </div>

            </a>

        </div>

    </div>

</div>

<!-- TOAST -->

<div class="toast" id="toast">

    <div class="toast-icon">
        <i data-lucide="check"></i>
    </div>

    <span id="toastMessage">Done</span>

</div>

<script>
/* =========================================================
   INITIALIZE LUCIDE
========================================================= */

function refreshIcons() {
    if (window.lucide) {
        lucide.createIcons();
    }
}

refreshIcons();

/* =========================================================
   SIDEBAR
========================================================= */

const sidebar = document.getElementById("sidebar");
const overlay = document.getElementById("sidebarOverlay");

function toggleSidebar() {
    sidebar.classList.toggle("open");

    overlay.classList.toggle(
        "show",
        sidebar.classList.contains("open")
    );
}

function closeSidebar() {
    sidebar.classList.remove("open");
    overlay.classList.remove("show");
}

/* =========================================================
   DARK MODE
========================================================= */

let savedTheme = null;

try {
    savedTheme = localStorage.getItem("hotelpro-theme");
} catch (error) {
    console.warn("Theme storage unavailable");
}

if (savedTheme === "dark") {
    document.body.classList.add("dark");
}

function updateThemeButton() {
    const button = document.getElementById("themeButton");

    if (!button) return;

    const dark = document.body.classList.contains("dark");

    button.innerHTML = dark ?
        '<i data-lucide="sun"></i>' :
        '<i data-lucide="moon"></i>';

    refreshIcons();
}

updateThemeButton();

function toggleDarkMode() {
    document.body.classList.toggle("dark");

    const dark = document.body.classList.contains("dark");

    try {
        localStorage.setItem(
            "hotelpro-theme",
            dark ? "dark" : "light"
        );
    } catch (error) {
        console.warn("Could not save theme preference");
    }

    updateThemeButton();

    showToast(
        dark ? "Dark mode enabled" : "Light mode enabled"
    );
}

/* =========================================================
   NOTIFICATIONS
========================================================= */

function toggleNotifications() {
    const dropdown = document.getElementById(
        "notificationDropdown"
    );

    const profile = document.getElementById(
        "profileDropdown"
    );

    profile.classList.remove("show");
    dropdown.classList.toggle("show");
}

/* =========================================================
   PROFILE
========================================================= */

function toggleProfile() {
    const dropdown = document.getElementById(
        "profileDropdown"
    );

    const notification = document.getElementById(
        "notificationDropdown"
    );

    notification.classList.remove("show");
    dropdown.classList.toggle("show");
}

/* =========================================================
   SEARCH
========================================================= */

const searchOverlay = document.getElementById("searchOverlay");
const searchInput = document.getElementById("globalSearch");

function openSearch() {
    searchOverlay.classList.add("show");

    setTimeout(() => {
        searchInput.focus();
    }, 100);
}

function closeSearch() {
    searchOverlay.classList.remove("show");
    searchInput.value = "";
    filterSearch("");
}

function closeSearchOutside(event) {
    if (event.target === searchOverlay) {
        closeSearch();
    }
}

searchInput.addEventListener("input", function() {
    filterSearch(
        this.value.trim().toLowerCase()
    );
});

function filterSearch(query) {
    const items = document.querySelectorAll(".search-result");

    items.forEach(function(item) {
        const text = (
            item.dataset.search || item.innerText
        ).toLowerCase();

        item.style.display = !query || text.includes(query) ? "flex" : "none";
    });
}

/* =========================================================
   FULLSCREEN
========================================================= */

function toggleFullscreen() {
    if (!document.fullscreenElement) {
        document.documentElement.requestFullscreen()
            .then(() => showToast("Fullscreen enabled"))
            .catch(() => showToast("Fullscreen is not available"));
    } else {
        document.exitFullscreen()
            .then(() => showToast("Fullscreen disabled"))
            .catch(() => showToast("Cannot exit fullscreen"));
    }
}

/* =========================================================
   TOAST
========================================================= */

let toastTimer;

function showToast(message) {
    const toast = document.getElementById("toast");
    const messageElement = document.getElementById("toastMessage");

    messageElement.textContent = message;
    toast.classList.add("show");

    clearTimeout(toastTimer);

    toastTimer = setTimeout(function() {
        toast.classList.remove("show");
    }, 2500);
}

/* =========================================================
   LOGOUT
========================================================= */

function confirmLogout(event) {
    const result = confirm(
        "Are you sure you want to logout?"
    );

    if (!result) {
        event.preventDefault();
        return false;
    }

    return true;
}

/* =========================================================
   KEYBOARD SHORTCUTS
========================================================= */

document.addEventListener("keydown", function(event) {

    if (
        (event.ctrlKey || event.metaKey) &&
        event.key.toLowerCase() === "k"
    ) {
        event.preventDefault();
        openSearch();
    }

    if (event.key === "Escape") {
        closeSearch();
        closeSidebar();

        document.getElementById(
            "notificationDropdown"
        ).classList.remove("show");

        document.getElementById(
            "profileDropdown"
        ).classList.remove("show");
    }

});

/* =========================================================
   CLOSE DROPDOWNS
========================================================= */

document.addEventListener("click", function(event) {

    const notificationWrapper = document.querySelector(
        ".notification-wrapper"
    );

    const profileWrapper = document.querySelector(
        ".profile-wrapper"
    );

    if (
        notificationWrapper &&
        !notificationWrapper.contains(event.target)
    ) {
        document.getElementById(
            "notificationDropdown"
        ).classList.remove("show");
    }

    if (
        profileWrapper &&
        !profileWrapper.contains(event.target)
    ) {
        document.getElementById(
            "profileDropdown"
        ).classList.remove("show");
    }

});

/* =========================================================
   MOBILE SIDEBAR
========================================================= */

document.querySelectorAll(
    ".sidebar .menu-item"
).forEach(function(item) {

    item.addEventListener("click", function() {
        if (window.innerWidth <= 950) {
            closeSidebar();
        }
    });

});

/* =========================================================
   RESIZE
========================================================= */

window.addEventListener("resize", function() {
    if (window.innerWidth > 950) {
        closeSidebar();
    }
});
</script>