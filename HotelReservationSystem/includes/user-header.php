<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| CURRENT PAGE
|--------------------------------------------------------------------------
*/

$currentPage = basename(
    (string)($_SERVER["PHP_SELF"] ?? "")
);

/*
|--------------------------------------------------------------------------
| USER INFORMATION
|--------------------------------------------------------------------------
*/

$headerUser = $_SESSION["user"] ?? [];

$headerUserName = trim(
    (string)(
        $headerUser["name"]
        ?? $headerUser["username"]
        ?? $headerUser["email"]
        ?? "User"
    )
);

$headerUserEmail = trim(
    (string)($headerUser["email"] ?? "")
);

$headerAvatar = (string)($headerUser['avatar_url'] ?? '');
// Refresh the avatar from MySQL when the current page has already opened PDO.
if (isset($pdo) && $pdo instanceof PDO && !empty($headerUser['id'])) {
    try {
        $avatarQuery = $pdo->prepare('SELECT avatar_url FROM users WHERE id = ? LIMIT 1');
        $avatarQuery->execute([(int)$headerUser['id']]);
        $headerAvatar = (string)($avatarQuery->fetchColumn() ?: $headerAvatar);
        $_SESSION['user']['avatar_url'] = $headerAvatar;
    } catch (Throwable $avatarError) {
        error_log('User header avatar: ' . $avatarError->getMessage());
    }
}
$headerAvatarValid = (bool)preg_match('~^avatars/[a-zA-Z0-9_.-]+$~', $headerAvatar)
    && is_file(dirname(__DIR__) . '/uploads/' . $headerAvatar);

$headerUserInitial = strtoupper(
    substr($headerUserName, 0, 1)
);

if ($headerUserInitial === "") {
    $headerUserInitial = "U";
}

/*
|--------------------------------------------------------------------------
| NOTIFICATIONS
|--------------------------------------------------------------------------
*/

$headerPendingBookings = max(
    0,
    (int)($pendingBookings ?? 0)
);

$headerPendingPayments = max(
    0,
    (int)($pendingPayments ?? 0)
);

$headerNotificationCount =
    $headerPendingBookings
    + $headerPendingPayments;

if (isset($pdo) && $pdo instanceof PDO && !empty($headerUser['id'])) {
    try {
        $unreadQuery = $pdo->prepare(
            'SELECT COUNT(*) FROM notifications
             WHERE user_id = ? AND read_at IS NULL'
        );
        $unreadQuery->execute([(int) $headerUser['id']]);
        $headerNotificationCount = (int) $unreadQuery->fetchColumn();
    } catch (Throwable $notifyError) {
        error_log('User header notifications: ' . $notifyError->getMessage());
    }
}

/*
|--------------------------------------------------------------------------
| NAVIGATION
|--------------------------------------------------------------------------
*/

$headerNav = [
    "dashboard.php" => [
        "icon"  => "fa-house",
        "label" => "Home"
    ],

    "hotels.php" => [
        "icon"  => "fa-hotel",
        "label" => "Hotels"
    ],

    "rooms.php" => [
        "icon"  => "fa-bed",
        "label" => "Rooms"
    ],

    "booking.php" => [
        "icon"  => "fa-calendar-check",
        "label" => "Book Now"
    ],

    "reservations.php" => [
        "icon"  => "fa-list-check",
        "label" => "Reservations"
    ]
];

/*
|--------------------------------------------------------------------------
| HELPER
|--------------------------------------------------------------------------
*/

if (!function_exists("userHeaderEscape")) {

    function userHeaderEscape(mixed $value): string
    {
        return htmlspecialchars(
            (string)$value,
            ENT_QUOTES,
            "UTF-8"
        );
    }
}

function userHeaderActive(
    string $page,
    string $currentPage
): string {
    return $page === $currentPage
        ? "active"
        : "";
}
?>

<style>
:root {
    --header-primary: #2563eb;
    --header-primary-dark: #1d4ed8;
    --header-text: #0f172a;
    --header-muted: #64748b;
    --header-border: #e2e8f0;
    --header-surface: rgba(255, 255, 255, .92);
    --header-danger: #ef4444;
    --header-shadow:
        0 14px 45px rgba(15, 23, 42, .08);
}

#userHeader {
    position: sticky;
    top: 0;
    z-index: 1500;
    width: 100%;
    border-bottom: 1px solid rgba(226, 232, 240, .8);
    background: var(--header-surface);
    box-shadow: var(--header-shadow);
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
}

#userHeader * {
    box-sizing: border-box;
}

#userHeader a {
    color: inherit;
    text-decoration: none;
}

/* Container */

#userHeader .header-container {
    width: min(1240px, calc(100% - 40px));
    min-height: 76px;
    margin: auto;

    display: flex;
    align-items: center;
    gap: 20px;
}

/* Logo */

#userHeader .header-logo {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;

    color: var(--header-primary);
    font-size: 20px;
    font-weight: 800;
    letter-spacing: -.4px;
}

#userHeader .header-logo-icon {
    width: 43px;
    height: 43px;

    display: grid;
    place-items: center;

    border-radius: 14px;

    color: white;
    background:
        linear-gradient(135deg,
            var(--header-primary),
            var(--header-primary-dark));

    box-shadow:
        0 10px 24px rgba(37, 99, 235, .28);
}

#userHeader .header-logo-icon i {
    font-size: 18px;
}

#userHeader .header-logo-icon img {
    width: 100%;
    height: 100%;
    display: block;
    object-fit: cover;
    object-position: center 27%;
    border-radius: inherit;
}

/* Desktop navigation */

#userHeader .header-nav {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;

    margin-left: auto;
}

#userHeader .header-nav-link {
    position: relative;

    display: inline-flex;
    align-items: center;
    gap: 7px;

    min-height: 42px;
    padding: 0 13px;

    border-radius: 11px;

    color: var(--header-muted);
    font-size: 12px;
    font-weight: 700;

    transition:
        color .2s ease,
        background .2s ease,
        transform .2s ease;
}

#userHeader .header-nav-link:hover {
    color: var(--header-primary);
    background: #eff6ff;
    transform: translateY(-1px);
}

#userHeader .header-nav-link.active {
    color: var(--header-primary);
    background:
        linear-gradient(135deg,
            #eff6ff,
            #eef2ff);
}

#userHeader .header-nav-link.active::after {
    content: "";

    position: absolute;
    left: 13px;
    right: 13px;
    bottom: 3px;

    height: 2px;
    border-radius: 10px;
    background: var(--header-primary);
}

/* Header actions */

#userHeader .header-actions {
    display: flex;
    align-items: center;
    gap: 8px;
}

#userHeader .header-icon-button {
    position: relative;

    width: 41px;
    height: 41px;

    display: grid;
    place-items: center;

    border: 1px solid var(--header-border);
    border-radius: 12px;

    color: var(--header-text);
    background: white;

    cursor: pointer;

    transition:
        color .2s ease,
        border-color .2s ease,
        background .2s ease,
        transform .2s ease;
}

#userHeader .header-icon-button:hover {
    color: var(--header-primary);
    border-color: #bfdbfe;
    background: #eff6ff;
    transform: translateY(-2px);
}

/* Notification */

#userHeader .notification-badge {
    position: absolute;
    top: -5px;
    right: -5px;

    min-width: 19px;
    height: 19px;
    padding: 0 5px;

    display: grid;
    place-items: center;

    border: 2px solid white;
    border-radius: 20px;

    color: white;
    background: var(--header-danger);

    font-size: 8px;
    font-weight: 800;
}

/* Profile */

#userHeader .header-profile {
    display: flex;
    align-items: center;
    gap: 10px;

    min-width: 0;
    padding: 4px 12px 4px 4px;

    border: 1px solid var(--header-border);
    border-radius: 50px;

    background: white;

    transition:
        border-color .2s ease,
        box-shadow .2s ease,
        transform .2s ease;
}

#userHeader .header-profile:hover {
    border-color: #bfdbfe;
    box-shadow:
        0 8px 22px rgba(37, 99, 235, .12);
    transform: translateY(-1px);
}

#userHeader .header-avatar {
    width: 38px;
    height: 38px;
    flex: 0 0 38px;

    display: grid;
    place-items: center;

    border-radius: 50%;

    color: white;
    background:
        linear-gradient(135deg,
            #2563eb,
            #14b8a6);

    font-size: 13px;
    font-weight: 800;
    overflow: hidden;
}
#userHeader .header-avatar img { width: 100%; height: 100%; display: block; object-fit: cover; border-radius: 50%; }

#userHeader .header-profile-info {
    min-width: 0;

    display: flex;
    flex-direction: column;
}

#userHeader .header-profile-name,
#userHeader .header-profile-email {
    max-width: 130px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

#userHeader .header-profile-name {
    color: var(--header-text);
    font-size: 11px;
    font-weight: 800;
}

#userHeader .header-profile-email {
    margin-top: 1px;
    color: var(--header-muted);
    font-size: 8px;
}

/* Mobile */

#userHeader .mobile-menu-button {
    display: none;
}

#userHeader .header-mobile-menu {
    display: none;

    padding: 8px 18px 18px;

    border-top: 1px solid var(--header-border);
    background: white;
}

#userHeader .header-mobile-menu.show {
    display: grid;
    gap: 5px;

    animation: headerMenuOpen .2s ease;
}

#userHeader .mobile-nav-link {
    display: flex;
    align-items: center;
    gap: 11px;

    min-height: 46px;
    padding: 0 14px;

    border-radius: 11px;

    color: var(--header-muted);
    font-size: 12px;
    font-weight: 700;
}

#userHeader .mobile-nav-link i {
    width: 18px;
    color: var(--header-primary);
    text-align: center;
}

#userHeader .mobile-nav-link:hover,
#userHeader .mobile-nav-link.active {
    color: var(--header-primary);
    background: #eff6ff;
}

#userHeader .mobile-nav-link.logout {
    margin-top: 5px;
    color: #dc2626;
    background: #fef2f2;
}

@keyframes headerMenuOpen {
    from {
        opacity: 0;
        transform: translateY(-7px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}


/* Theme tokens shared by every user page */

:root {
    --surface: #ffffff;
    --surface-2: #f8fafc;
    --surface-3: #eff6ff;
    --line: #e2e8f0;
    --ink: #0f172a;
    --ink-2: #334155;
}

body {
    transition: background-color .25s ease, color .25s ease;
}

body.dark {
    color-scheme: dark;

    --surface: #111a2e;
    --surface-2: #0d1526;
    --surface-3: #16264a;
    --line: #26334a;
    --ink: #f1f5f9;
    --ink-2: #cbd5e1;

    --dark: #f1f5f9;
    --dark-2: #e2e8f0;
    --white: #111a2e;
    --light: #0b1220;
    --border: #26334a;
    --border-light: #1e293b;
    --muted: #94a3b8;
    --muted-light: #64748b;
    --primary-soft: #16264a;
    --green-soft: #0b2e22;
    --orange-soft: #33200c;
    --yellow-soft: #33280c;
    --red-soft: #381518;
    --purple-soft: #261a4a;
    --cyan-soft: #0b2f38;
    --shadow: 0 12px 35px rgba(0, 0, 0, .35);

    background: var(--light);
    color: var(--ink);
}

body.dark input,
body.dark select,
body.dark textarea {
    color: var(--ink);
    background-color: var(--surface-2);
    border-color: var(--line);
}

body.dark input::placeholder,
body.dark textarea::placeholder {
    color: #64748b;
}

body.dark img {
    filter: brightness(.92);
}

/* Notification button + panel */

#userHeader .header-icon-button {
    position: relative;
}

#userHeader .notification-badge {
    border-color: var(--header-surface-solid, #fff);
}

body.dark #userHeader .notification-badge {
    border-color: #111827;
}

.wb-notify-panel {
    position: fixed;
    z-index: 1600;
    top: 84px;
    right: max(20px, calc((100vw - 1240px) / 2));
    width: min(390px, calc(100vw - 24px));
    max-height: min(560px, calc(100vh - 110px));
    display: none;
    flex-direction: column;
    overflow: hidden;

    color: var(--ink);
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 20px;
    box-shadow: 0 24px 60px rgba(15, 23, 42, .18);
}

.wb-notify-panel.show {
    display: flex;
    animation: wbNotifyIn .18s ease;
}

@keyframes wbNotifyIn {
    from {
        opacity: 0;
        transform: translateY(-6px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.wb-notify-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 16px 18px;
    border-bottom: 1px solid var(--line);
}

.wb-notify-head strong {
    font-size: 16px;
    letter-spacing: -.2px;
}

.wb-notify-actions {
    display: flex;
    align-items: center;
    gap: 6px;
}

.wb-notify-actions button {
    border: 0;
    cursor: pointer;
    font: inherit;
    font-size: 12px;
    font-weight: 700;
    color: #2563eb;
    background: transparent;
    padding: 6px 9px;
    border-radius: 9px;
}

.wb-notify-actions button:hover {
    background: var(--surface-3);
}

.wb-notify-actions button:disabled {
    opacity: .4;
    cursor: default;
}

.wb-notify-list {
    overflow-y: auto;
    overscroll-behavior: contain;
}

.wb-notify-item {
    display: grid;
    grid-template-columns: 38px 1fr 10px;
    gap: 12px;
    align-items: start;
    padding: 14px 18px;
    color: inherit;
    text-decoration: none;
    border-bottom: 1px solid var(--line);
    transition: background .15s ease;
}

.wb-notify-item:last-child {
    border-bottom: 0;
}

.wb-notify-item:hover {
    background: var(--surface-2);
}

.wb-notify-item.unread {
    background: var(--surface-3);
}

.wb-notify-icon {
    width: 38px;
    height: 38px;
    display: grid;
    place-items: center;
    border-radius: 12px;
    font-size: 15px;
    color: #2563eb;
    background: var(--surface-3);
}

.wb-notify-item.unread .wb-notify-icon {
    color: #fff;
    background: #2563eb;
}

.wb-notify-text strong {
    display: block;
    font-size: 13.5px;
    line-height: 1.35;
}

.wb-notify-text p {
    margin: 3px 0 0;
    font-size: 12.5px;
    line-height: 1.5;
    color: var(--muted, #64748b);
}

.wb-notify-text time {
    display: block;
    margin-top: 5px;
    font-size: 11px;
    color: var(--muted-light, #94a3b8);
}

.wb-notify-dot {
    width: 9px;
    height: 9px;
    margin-top: 6px;
    border-radius: 50%;
    background: #ef4444;
    visibility: hidden;
}

.wb-notify-item.unread .wb-notify-dot {
    visibility: visible;
}

.wb-notify-empty {
    padding: 38px 24px;
    text-align: center;
    font-size: 13px;
    color: var(--muted, #64748b);
}

.wb-notify-empty i {
    display: block;
    margin-bottom: 10px;
    font-size: 26px;
    opacity: .5;
}

@media (max-width: 560px) {
    .wb-notify-panel {
        top: 76px;
        right: 12px;
        left: 12px;
        width: auto;
    }
}

/* Dark mode */

body.dark {
    --header-text: #f8fafc;
    --header-muted: #94a3b8;
    --header-border: #334155;
    --header-surface: rgba(15, 23, 42, .93);
}

body.dark #userHeader .header-icon-button,
body.dark #userHeader .header-profile,
body.dark #userHeader .header-mobile-menu {
    background: #111827;
}

body.dark #userHeader .header-nav-link:hover,
body.dark #userHeader .header-nav-link.active,
body.dark #userHeader .mobile-nav-link:hover,
body.dark #userHeader .mobile-nav-link.active {
    background: rgba(37, 99, 235, .16);
}

/* Responsive */

@media (max-width: 1080px) {
    #userHeader .header-nav-link {
        padding: 0 9px;
        font-size: 11px;
    }

    #userHeader .header-profile-info {
        display: none;
    }

    #userHeader .header-profile {
        padding-right: 4px;
    }
}

@media (max-width: 900px) {
    #userHeader .header-nav {
        display: none;
    }

    #userHeader .header-actions {
        margin-left: auto;
    }

    #userHeader .mobile-menu-button {
        display: grid;
    }
}

@media (max-width: 560px) {
    #userHeader .header-container {
        width: calc(100% - 22px);
        min-height: 68px;
        gap: 8px;
    }

    #userHeader .header-logo {
        font-size: 17px;
    }

    #userHeader .header-logo-icon {
        width: 38px;
        height: 38px;
    }

    #userHeader .header-profile {
        display: none;
    }
}
</style>

<nav id="userHeader">

    <div class="header-container">

        <!-- Logo -->

        <a href="dashboard.php" class="header-logo">

            <span class="header-logo-icon">
                <img src="../assets/images/we-booking-logo.jpg" alt="We Booking logo">
            </span>

            <span>We Booking</span>

        </a>

        <!-- Desktop navigation -->

        <div class="header-nav">

            <?php foreach ($headerNav as $page => $item): ?>

            <a href="<?= userHeaderEscape($page) ?>" class="header-nav-link <?= userHeaderActive(
                        $page,
                        $currentPage
                    ) ?>">
                <i class="fa-solid <?= userHeaderEscape(
                        $item["icon"]
                    ) ?>"></i>

                <span>
                    <?= userHeaderEscape($item["label"]) ?>
                </span>
            </a>

            <?php endforeach; ?>

        </div>

        <!-- Tools -->

        <div class="header-actions">

            <button type="button" class="header-icon-button notification-button" id="notificationBtn"
                aria-label="Notifications">
                <i class="fa-regular fa-bell"></i>

                <?php if ($headerNotificationCount > 0): ?>

                <span class="notification-badge">

                    <?= $headerNotificationCount > 99
                            ? "99+"
                            : $headerNotificationCount ?>

                </span>

                <?php endif; ?>

            </button>

            <button type="button" class="header-icon-button" id="themeBtn" aria-label="Change theme">
                <i class="fa-solid fa-moon" id="themeIcon"></i>
            </button>

        </div>

        <!-- Profile -->

        <a href="profile.php" class="header-profile" aria-label="Open profile">
            <span class="header-avatar">
                <?php if ($headerAvatarValid): ?>
                    <img src="../uploads/<?= userHeaderEscape($headerAvatar) ?>" alt="Profile photo">
                <?php else: ?>
                    <?= userHeaderEscape($headerUserInitial) ?>
                <?php endif; ?>
            </span>

            <span class="header-profile-info">

                <span class="header-profile-name">
                    <?= userHeaderEscape($headerUserName) ?>
                </span>

                <span class="header-profile-email">
                    <?= userHeaderEscape($headerUserEmail) ?>
                </span>

            </span>
        </a>

        <!-- Mobile button -->

        <button type="button" class="header-icon-button mobile-menu-button" id="mobileMenuBtn" aria-label="Open menu"
            aria-expanded="false" aria-controls="headerMobileMenu">
            <i class="fa-solid fa-bars"></i>
        </button>

    </div>

    <!-- Mobile menu -->

    <div class="header-mobile-menu" id="headerMobileMenu">

        <?php foreach ($headerNav as $page => $item): ?>

        <a href="<?= userHeaderEscape($page) ?>" class="mobile-nav-link <?= userHeaderActive(
                    $page,
                    $currentPage
                ) ?>">
            <i class="fa-solid <?= userHeaderEscape(
                    $item["icon"]
                ) ?>"></i>

            <?= userHeaderEscape($item["label"]) ?>
        </a>

        <?php endforeach; ?>

        <a href="profile.php" class="mobile-nav-link <?= userHeaderActive(
                "profile.php",
                $currentPage
            ) ?>">
            <i class="fa-solid fa-user"></i>
            Profile
        </a>

        <a href="../auth/logout.php" class="mobile-nav-link logout">
            <i class="fa-solid fa-right-from-bracket"></i>
            Logout
        </a>

    </div>

</nav>

<div class="wb-notify-panel" id="wbNotifyPanel" role="dialog" aria-label="Notifications" aria-hidden="true">
    <div class="wb-notify-head">
        <strong>Notifications</strong>
        <div class="wb-notify-actions">
            <button type="button" id="wbNotifyReadAll" disabled>Mark all as read</button>
            <button type="button" id="wbNotifyClose" aria-label="Close notifications">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
    </div>
    <div class="wb-notify-list" id="wbNotifyList">
        <div class="wb-notify-empty">Loading…</div>
    </div>
</div>


<script>
(() => {

    const body = document.body;

    const menuButton =
        document.getElementById("mobileMenuBtn");

    const mobileMenu =
        document.getElementById("headerMobileMenu");

    const themeButton =
        document.getElementById("themeBtn");

    const themeIcon =
        document.getElementById("themeIcon");

    /*
    |--------------------------------------------------------------------------
    | Mobile menu
    |--------------------------------------------------------------------------
    */

    function closeMobileMenu() {

        mobileMenu?.classList.remove("show");

        menuButton?.setAttribute(
            "aria-expanded",
            "false"
        );

        const icon =
            menuButton?.querySelector("i");

        icon?.classList.add("fa-bars");
        icon?.classList.remove("fa-xmark");
    }

    menuButton?.addEventListener(
        "click",
        function() {

            const isOpen =
                mobileMenu?.classList.toggle("show") ??
                false;

            this.setAttribute(
                "aria-expanded",
                String(isOpen)
            );

            const icon =
                this.querySelector("i");

            icon?.classList.toggle(
                "fa-bars",
                !isOpen
            );

            icon?.classList.toggle(
                "fa-xmark",
                isOpen
            );
        }
    );

    /*
    |--------------------------------------------------------------------------
    | Dark mode (one key for every page)
    |--------------------------------------------------------------------------
    */

    const THEME_KEY = "wb-theme";

    function readTheme() {
        try {
            return localStorage.getItem(THEME_KEY) ||
                localStorage.getItem("travelora-theme") ||
                localStorage.getItem("travelora_theme") ||
                "light";
        } catch (error) {
            return "light";
        }
    }

    function applyTheme(theme) {

        const dark = theme === "dark";

        body.classList.toggle("dark", dark);

        themeIcon?.classList.toggle("fa-moon", !dark);
        themeIcon?.classList.toggle("fa-sun", dark);

        themeButton?.setAttribute(
            "aria-label",
            dark ? "Switch to light mode" : "Switch to dark mode"
        );
    }

    applyTheme(readTheme());

    themeButton?.addEventListener("click", function() {

        const nextTheme =
            body.classList.contains("dark") ? "light" : "dark";

        try {
            localStorage.setItem(THEME_KEY, nextTheme);
        } catch (error) {}

        applyTheme(nextTheme);
    });

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    */

    const bell = document.getElementById("notificationBtn");
    const panel = document.getElementById("wbNotifyPanel");
    const list = document.getElementById("wbNotifyList");
    const readAll = document.getElementById("wbNotifyReadAll");
    const closePanel = document.getElementById("wbNotifyClose");

    function esc(value) {
        const div = document.createElement("div");
        div.textContent = String(value ?? "");
        return div.innerHTML;
    }

    function timeAgo(iso) {

        const seconds = Math.max(
            0,
            (Date.now() - new Date(iso).getTime()) / 1000
        );

        if (seconds < 60) return "Just now";
        if (seconds < 3600) return Math.floor(seconds / 60) + " min ago";
        if (seconds < 86400) return Math.floor(seconds / 3600) + " h ago";
        if (seconds < 604800) return Math.floor(seconds / 86400) + " d ago";

        return new Date(iso).toLocaleDateString();
    }

    function iconFor(title) {

        const t = String(title).toLowerCase();

        if (t.includes("payment")) return "fa-credit-card";
        if (t.includes("cancel")) return "fa-calendar-xmark";
        if (t.includes("confirm")) return "fa-circle-check";
        if (t.includes("check")) return "fa-key";

        return "fa-bell";
    }

    function setBadge(count) {

        if (!bell) return;

        let badge = bell.querySelector(".notification-badge");

        if (count < 1) {
            badge?.remove();
            return;
        }

        if (!badge) {
            badge = document.createElement("span");
            badge.className = "notification-badge";
            bell.appendChild(badge);
        }

        badge.textContent = count > 99 ? "99+" : String(count);
        readAll.disabled = false;
    }

    function render(items, unread) {

        setBadge(unread);
        readAll.disabled = unread < 1;

        if (!items.length) {
            list.innerHTML =
                '<div class="wb-notify-empty">' +
                '<i class="fa-regular fa-bell-slash"></i>' +
                "You have no notifications yet.</div>";
            return;
        }

        list.innerHTML = items.map(function(item) {
            return (
                '<a class="wb-notify-item' + (item.read ? "" : " unread") +
                '" href="' + esc(item.url) + '" data-id="' + item.id + '">' +
                '<span class="wb-notify-icon"><i class="fa-solid ' +
                iconFor(item.title) + '"></i></span>' +
                '<span class="wb-notify-text"><strong>' + esc(item.title) +
                "</strong><p>" + esc(item.message) + "</p><time>" +
                esc(timeAgo(item.created_at)) + "</time></span>" +
                '<span class="wb-notify-dot"></span></a>'
            );
        }).join("");
    }

    async function loadNotifications(markId, markAll) {

        const options = {
            credentials: "same-origin",
            headers: { "X-Requested-With": "fetch" }
        };

        if (markId || markAll) {
            const form = new FormData();
            if (markId) form.append("id", markId);
            options.method = "POST";
            options.body = form;
        }

        try {
            const response = await fetch("notifications.php", options);
            const data = await response.json();

            if (!data.ok) throw new Error(data.message || "Failed");

            render(data.items, data.unread);

        } catch (error) {
            list.innerHTML =
                '<div class="wb-notify-empty">' +
                "Could not load notifications. Please try again.</div>";
        }
    }

    function setPanel(open) {
        panel?.classList.toggle("show", open);
        panel?.setAttribute("aria-hidden", String(!open));
        if (open) loadNotifications();
    }

    bell?.addEventListener("click", function(event) {
        event.stopPropagation();
        setPanel(!panel.classList.contains("show"));
    });

    closePanel?.addEventListener("click", function() {
        setPanel(false);
    });

    readAll?.addEventListener("click", function() {
        loadNotifications(0, true);
    });

    list?.addEventListener("click", function(event) {

        const item = event.target.closest(".wb-notify-item.unread");

        if (item) {
            // Mark as read in the background; the link still opens right away.
            const form = new FormData();
            form.append("id", item.dataset.id);

            fetch("notifications.php", {
                method: "POST",
                body: form,
                credentials: "same-origin",
                keepalive: true,
                headers: { "X-Requested-With": "fetch" }
            });
        }
    });

    document.addEventListener("click", function(event) {
        if (
            panel?.classList.contains("show") &&
            !panel.contains(event.target) &&
            !bell?.contains(event.target)
        ) {
            setPanel(false);
        }
    });

    /*
    |--------------------------------------------------------------------------
    | Close menu
    |--------------------------------------------------------------------------
    */

    document.addEventListener(
        "click",
        function(event) {

            if (
                mobileMenu?.classList.contains("show") &&
                !mobileMenu.contains(event.target) &&
                !menuButton?.contains(event.target)
            ) {
                closeMobileMenu();
            }
        }
    );

    document.addEventListener(
        "keydown",
        function(event) {

            if (event.key === "Escape") {
                closeMobileMenu();
                setPanel(false);
            }
        }
    );

    window.addEventListener(
        "resize",
        function() {

            if (window.innerWidth > 900) {
                closeMobileMenu();
            }
        }
    );

})();
</script>
