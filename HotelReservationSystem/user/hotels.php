<?php

declare(strict_types=1);

session_start();

require_once dirname(__DIR__) . "/config/database.php";

/*
|--------------------------------------------------------------------------
| AUTHENTICATION
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION["user"])) {
    header("Location: ../auth/login.php");
    exit;
}

$user = $_SESSION["user"];

/*
|--------------------------------------------------------------------------
| HELPER
|--------------------------------------------------------------------------
*/

function e(mixed $value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

function hotelImageUrl(?string $image): string
{
    $image = trim((string)$image);
    if ($image === "") {
        return "https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=1000&q=85";
    }
    if (preg_match('~^https?://~i', $image)) {
        return $image;
    }
    return "../uploads/hotels/" . rawurlencode(basename($image));
}

function googleMapsUrl(?string $address, ?string $city = null): string
{
    $location = trim((string)$address);
    if ($location === "") {
        $location = trim((string)$city);
    }

    return $location === ""
        ? ""
        : "https://www.google.com/maps/search/?api=1&query=" . rawurlencode($location);
}

/*
|--------------------------------------------------------------------------
| USER
|--------------------------------------------------------------------------
*/

$userName = $user["name"]
    ?? $user["email"]
    ?? "User";

$userInitial = strtoupper(
    substr((string)$userName, 0, 1)
);

$userEmail = trim((string)($user["email"] ?? ""));

$pendingBookings = 0;
$pendingPayments = 0;

try {
    $userId = (int)($user["id"] ?? 0);
    $stmt = $pdo->prepare("
        SELECT
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_bookings,
            SUM(CASE WHEN payment_status IN ('unpaid', 'pending') THEN 1 ELSE 0 END) AS pending_payments
        FROM reservations
        WHERE user_id = ?
    ");
    $stmt->execute([$userId]);
    $headerStats = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $pendingBookings = (int)($headerStats["pending_bookings"] ?? 0);
    $pendingPayments = (int)($headerStats["pending_payments"] ?? 0);
} catch (PDOException $e) {
    error_log("Hotels header statistics: " . $e->getMessage());
}

/*
|--------------------------------------------------------------------------
| SEARCH / FILTER
|--------------------------------------------------------------------------
*/

$search = trim(
    (string)($_GET["search"] ?? "")
);

$city = trim(
    (string)($_GET["city"] ?? "")
);

$sort = $_GET["sort"] ?? "newest";

$page = max(
    1,
    (int)($_GET["page"] ?? 1)
);

$perPage = 9;

$offset = ($page - 1) * $perPage;

/*
|--------------------------------------------------------------------------
| SORT
|--------------------------------------------------------------------------
*/

$allowedSorts = [
    "newest",
    "name",
    "price_low",
    "price_high",
    "rooms"
];

if (!in_array($sort, $allowedSorts, true)) {
    $sort = "newest";
}

$orderBy = match ($sort) {

    "name" =>
        "h.name ASC",

    "price_low" =>
        "starting_price ASC",

    "price_high" =>
        "starting_price DESC",

    "rooms" =>
        "room_count DESC",

    default =>
        "h.id DESC"
};

/*
|--------------------------------------------------------------------------
| HOTEL IMAGE
|--------------------------------------------------------------------------
|
| Database មិនចាំបាច់មាន image column
| ប្រើ image ខាងក្រៅជាបណ្តោះអាសន្ន។
|
*/

$hotelImages = [

    "https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=1000&q=85",

    "https://images.unsplash.com/photo-1551882547-ff40c63fe5fa?auto=format&fit=crop&w=1000&q=85",

    "https://images.unsplash.com/photo-1542314831-068cd1dbfeeb?auto=format&fit=crop&w=1000&q=85",

    "https://images.unsplash.com/photo-1564501049412-61c2a3083791?auto=format&fit=crop&w=1000&q=85",

    "https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?auto=format&fit=crop&w=1000&q=85",

    "https://images.unsplash.com/photo-1578683010236-d716f9a3f461?auto=format&fit=crop&w=1000&q=85",

    "https://images.unsplash.com/photo-1590490360182-c33d57733427?auto=format&fit=crop&w=1000&q=85",

    "https://images.unsplash.com/photo-1601918774946-25832a4be0d6?auto=format&fit=crop&w=1000&q=85",

    "https://images.unsplash.com/photo-1566665797739-1674de7a421a?auto=format&fit=crop&w=1000&q=85"
];

/*
|--------------------------------------------------------------------------
| CITIES
|--------------------------------------------------------------------------
*/

$cities = [];

try {

    $stmt = $pdo->query("
        SELECT DISTINCT city
        FROM hotels
        WHERE status = 'active'
          AND city IS NOT NULL
          AND city <> ''
        ORDER BY city ASC
    ");

    $cities = $stmt->fetchAll(PDO::FETCH_COLUMN);

} catch (PDOException $e) {

    error_log(
        "Hotels cities error: " .
        $e->getMessage()
    );
}

/*
|--------------------------------------------------------------------------
| COUNT HOTELS
|--------------------------------------------------------------------------
*/

$totalHotels = 0;

try {

    $countSql = "
        SELECT COUNT(*)
        FROM hotels h
        WHERE h.status = 'active'
    ";

    $countParams = [];

    if ($search !== "") {

        $countSql .= "
            AND (
                h.name LIKE ?
                OR h.city LIKE ?
                OR h.address LIKE ?
                OR h.description LIKE ?
            )
        ";

        $keyword = "%" . $search . "%";

        $countParams = [
            $keyword,
            $keyword,
            $keyword,
            $keyword
        ];
    }

    if ($city !== "") {

        $countSql .= "
            AND h.city = ?
        ";

        $countParams[] = $city;
    }

    $stmt = $pdo->prepare($countSql);

    $stmt->execute($countParams);

    $totalHotels = (int)$stmt->fetchColumn();

} catch (PDOException $e) {

    error_log(
        "Hotels count error: " .
        $e->getMessage()
    );
}

/*
|--------------------------------------------------------------------------
| TOTAL PAGES
|--------------------------------------------------------------------------
*/

$totalPages = max(
    1,
    (int)ceil(
        $totalHotels / $perPage
    )
);

if ($page > $totalPages) {
    $page = $totalPages;

    $offset =
        ($page - 1) * $perPage;
}

/*
|--------------------------------------------------------------------------
| FETCH HOTELS
|--------------------------------------------------------------------------
|
| hotels + rooms
|
| hotels.id
|      ↓
| rooms.hotel_id
|
*/

$hotels = [];

try {

    $sql = "
        SELECT

            h.id,
            h.name,
            h.address,
            h.city,
            h.phone,
            h.email,
            h.website,
            h.rating,
            h.description,
            h.image,
            h.status,
            h.created_at,

            COUNT(rm.id) AS room_count,

            MIN(rm.price) AS starting_price,

            COUNT(
                CASE
                    WHEN rm.status = 'available'
                    THEN 1
                END
            ) AS available_rooms

        FROM hotels h

        LEFT JOIN rooms rm
            ON rm.hotel_id = h.id

        WHERE h.status = 'active'
    ";

    $params = [];

    /*
    |--------------------------------------------------------------------------
    | SEARCH
    |--------------------------------------------------------------------------
    */

    if ($search !== "") {

        $sql .= "
            AND (
                h.name LIKE ?
                OR h.city LIKE ?
                OR h.address LIKE ?
                OR h.description LIKE ?
            )
        ";

        $keyword = "%" . $search . "%";

        $params[] = $keyword;
        $params[] = $keyword;
        $params[] = $keyword;
        $params[] = $keyword;
    }

    /*
    |--------------------------------------------------------------------------
    | CITY
    |--------------------------------------------------------------------------
    */

    if ($city !== "") {

        $sql .= "
            AND h.city = ?
        ";

        $params[] = $city;
    }

    /*
    |--------------------------------------------------------------------------
    | GROUP
    |--------------------------------------------------------------------------
    */

    $sql .= "
        GROUP BY

            h.id,
            h.name,
            h.address,
            h.city,
            h.phone,
            h.email,
            h.website,
            h.rating,
            h.description,
            h.image,
            h.status,
            h.created_at

        ORDER BY
            {$orderBy}

        LIMIT {$perPage}
        OFFSET {$offset}
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $hotels =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log(
        "Hotels query error: " .
        $e->getMessage()
    );
}

/*
|--------------------------------------------------------------------------
| BUILD QUERY URL
|--------------------------------------------------------------------------
*/

function pageUrl(
    int $page,
    string $search,
    string $city,
    string $sort
): string {

    $params = [
        "page" => $page
    ];

    if ($search !== "") {
        $params["search"] = $search;
    }

    if ($city !== "") {
        $params["city"] = $city;
    }

    if ($sort !== "newest") {
        $params["sort"] = $sort;
    }

    return "?" . http_build_query($params);
}

?>
<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        We Booking - Hotels
    </title>

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com">

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
    :root {

        --primary: #2563eb;
        --primary-dark: #1d4ed8;

        --dark: #0f172a;

        --muted: #64748b;

        --light: #f8fafc;

        --white: #ffffff;

        --border: var(--line);

        --green: #16a34a;

        --orange: #f97316;

        --red: #ef4444;

        --radius: 20px;

        --shadow:
            0 10px 35px rgba(15, 23, 42, .07);

    }

    * {
        box-sizing: border-box;
        margin: 0;
        padding: 0;
    }

    body {

        font-family:
            "Plus Jakarta Sans",
            sans-serif;

        background:
            var(--light);

        color:
            var(--dark);

    }

    a {
        text-decoration: none;
        color: inherit;
    }

    button,
    input,
    select {
        font-family: inherit;
    }

    .container {

        width:
            min(1240px,
                calc(100% - 40px));

        margin:
            auto;

    }

    /* =====================================================
       NAVBAR
    ===================================================== */

    .navbar {

        position:
            sticky;

        top:
            0;

        z-index:
            1000;

        background:
            rgba(255, 255, 255, .94);

        backdrop-filter:
            blur(15px);

        border-bottom:
            1px solid var(--border);

    }

    .nav-inner {

        min-height:
            76px;

        display:
            flex;

        align-items:
            center;

        justify-content:
            space-between;

        gap:
            20px;

    }

    .logo {

        display:
            flex;

        align-items:
            center;

        gap:
            10px;

        color:
            var(--primary);

        font-weight:
            800;

        font-size:
            21px;

        white-space:
            nowrap;

    }

    .logo-icon {

        width:
            42px;

        height:
            42px;

        border-radius:
            13px;

        display:
            flex;

        align-items:
            center;

        justify-content:
            center;

        color:
            white;

        background:
            linear-gradient(135deg,
                #2563eb,
                #1d4ed8);

    }

    .nav-links {

        display:
            flex;

        align-items:
            center;

        gap:
            25px;

    }

    .nav-links a {

        font-size:
            13px;

        font-weight:
            700;

        color:
            var(--muted);

        transition:
            .2s;

    }

    .nav-links a:hover,
    .nav-links a.active {

        color:
            var(--primary);

    }

    .profile {

        display:
            flex;

        align-items:
            center;

        gap:
            9px;

        border:
            1px solid var(--border);

        border-radius:
            50px;

        padding:
            4px 13px 4px 4px;

        background:
            var(--surface);

    }

    .avatar {

        width:
            38px;

        height:
            38px;

        border-radius:
            50%;

        display:
            flex;

        align-items:
            center;

        justify-content:
            center;

        color:
            white;

        background:
            var(--primary);

        font-weight:
            800;

    }

    .profile-name {

        font-size:
            12px;

        font-weight:
            700;

        max-width:
            120px;

        overflow:
            hidden;

        text-overflow:
            ellipsis;

        white-space:
            nowrap;

    }

    .profile-info { display: flex; flex-direction: column; min-width: 0; }
    .profile-email { color: var(--muted); font-size: 9px; max-width: 125px; overflow: hidden; text-overflow: ellipsis; }
    .nav-tools { display: flex; align-items: center; gap: 8px; }
    .icon-btn { width: 40px; height: 40px; display: grid; place-items: center; position: relative; border: 1px solid var(--border); border-radius: 12px; color: var(--dark); background: var(--surface); cursor: pointer; }
    .notification-dot { position: absolute; width: 8px; height: 8px; top: 8px; right: 8px; border: 2px solid #fff; border-radius: 50%; background: #ef4444; }
    .mobile-menu-btn { display: none; }
    .mobile-menu { display: none; padding: 10px 20px 18px; border-top: 1px solid var(--border); background: var(--surface); }
    .mobile-menu.show { display: grid; gap: 6px; }
    .mobile-menu a { padding: 12px 14px; border-radius: 10px; color: var(--muted); font-weight: 700; }
    .mobile-menu a:hover, .mobile-menu a.active { color: var(--primary); background: var(--surface-3); }
    .mobile-menu i, .nav-links i { margin-right: 6px; }

    body.dark { --dark: #f8fafc; --muted: #94a3b8; --border: #334155; background: #0f172a; }
    body.dark .navbar, body.dark .mobile-menu, body.dark .profile,
    body.dark .icon-btn, body.dark .hotel-card, body.dark .filter-card { background: #111827 !important; }

    /* =====================================================
       PAGE HEADER
    ===================================================== */

    .page-header {

        padding:
            55px 0 45px;

        background:
            linear-gradient(135deg,
                #eff6ff,
                #ffffff);

        border-bottom:
            1px solid var(--border);

    }

    .breadcrumb {

        display:
            flex;

        align-items:
            center;

        gap:
            8px;

        font-size:
            11px;

        color:
            var(--muted);

        margin-bottom:
            15px;

    }

    .breadcrumb a {

        color:
            var(--primary);

        font-weight:
            700;

    }

    .page-header-content {

        display:
            flex;

        justify-content:
            space-between;

        align-items:
            center;

        gap:
            30px;

    }

    .page-header h1 {

        font-size:
            clamp(30px,
                5vw,
                46px);

        line-height:
            1.15;

        font-weight:
            800;

        letter-spacing:
            -1.5px;

    }

    .page-header p {

        margin-top:
            10px;

        color:
            var(--muted);

        max-width:
            600px;

        font-size:
            14px;

    }

    .hotel-count {

        background:
            var(--surface);

        border:
            1px solid var(--border);

        border-radius:
            16px;

        padding:
            17px 22px;

        text-align:
            center;

        box-shadow:
            var(--shadow);

        min-width:
            140px;

    }

    .hotel-count strong {

        display:
            block;

        font-size:
            27px;

        color:
            var(--primary);

    }

    .hotel-count span {

        font-size:
            11px;

        color:
            var(--muted);

    }

    /* =====================================================
       FILTER
    ===================================================== */

    .filter-card {

        margin-top:
            25px;

        background:
            var(--surface);

        border:
            1px solid var(--border);

        border-radius:
            20px;

        padding:
            18px;

        box-shadow:
            var(--shadow);

    }

    .filter-form {

        display:
            grid;

        grid-template-columns:
            1.8fr 1fr 1fr auto;

        gap:
            10px;

    }

    .input-box {

        min-height:
            52px;

        display:
            flex;

        align-items:
            center;

        gap:
            10px;

        padding:
            0 14px;

        background:
            var(--surface-2);

        border:
            1px solid var(--border);

        border-radius:
            13px;

    }

    .input-box i {

        color:
            var(--muted);

    }

    .input-box input,
    .input-box select {

        width:
            100%;

        border:
            none;

        outline:
            none;

        background:
            transparent;

        font-size:
            12px;

        font-weight:
            600;

        color:
            var(--dark);

    }

    .filter-btn {

        border:
            none;

        background:
            var(--primary);

        color:
            white;

        border-radius:
            13px;

        padding:
            0 24px;

        min-height:
            52px;

        cursor:
            pointer;

        font-size:
            12px;

        font-weight:
            800;

    }

    .filter-btn:hover {

        background:
            var(--primary-dark);

    }

    .clear-btn {

        margin-top:
            12px;

        display:
            inline-flex;

        align-items:
            center;

        gap:
            6px;

        color:
            var(--red);

        font-size:
            11px;

        font-weight:
            700;

    }

    /* =====================================================
       MAIN
    ===================================================== */

    main {

        padding:
            35px 0 70px;

    }

    .results-header {

        display:
            flex;

        align-items:
            center;

        justify-content:
            space-between;

        gap:
            20px;

        margin-bottom:
            22px;

    }

    .results-header h2 {

        font-size:
            21px;

        font-weight:
            800;

    }

    .results-header p {

        color:
            var(--muted);

        font-size:
            11px;

        margin-top:
            4px;

    }

    /* =====================================================
       HOTEL GRID
    ===================================================== */

    .hotel-grid {

        display:
            grid;

        grid-template-columns:
            repeat(3, 1fr);

        gap:
            23px;

    }

    .hotel-card {

        overflow:
            hidden;

        background:
            var(--surface);

        border:
            1px solid var(--border);

        border-radius:
            20px;

        box-shadow:
            var(--shadow);

        transition:
            .3s;

    }

    .hotel-card:hover {

        transform:
            translateY(-6px);

        box-shadow:
            0 20px 45px rgba(15, 23, 42, .13);

    }

    .hotel-image {

        height:
            220px;

        position:
            relative;

        overflow:
            hidden;

    }

    .hotel-image img {

        width:
            100%;

        height:
            100%;

        object-fit:
            cover;

        transition:
            .4s;

    }

    .hotel-card:hover .hotel-image img {

        transform:
            scale(1.06);

    }

    .favorite {

        position:
            absolute;

        top:
            13px;

        right:
            13px;

        width:
            38px;

        height:
            38px;

        border:
            none;

        border-radius:
            50%;

        background:
            rgba(255, 255, 255, .96);

        color:
            var(--red);

        cursor:
            pointer;

        box-shadow:
            0 5px 15px rgba(0, 0, 0, .1);

    }

    .hotel-status {

        position:
            absolute;

        left:
            13px;

        top:
            13px;

        padding:
            6px 10px;

        border-radius:
            50px;

        background:
            #dcfce7;

        color:
            #15803d;

        font-size:
            9px;

        font-weight:
            800;

        text-transform:
            uppercase;

    }

    .rating {

        position:
            absolute;

        left:
            13px;

        bottom:
            13px;

        background:
            var(--surface);

        border-radius:
            50px;

        padding:
            6px 10px;

        font-size:
            10px;

        font-weight:
            800;

    }

    .rating i {

        color:
            #f59e0b;

    }

    .hotel-body {

        padding:
            18px;

    }

    .hotel-name {

        font-size:
            17px;

        font-weight:
            800;

        white-space:
            nowrap;

        overflow:
            hidden;

        text-overflow:
            ellipsis;

    }

    .location {

        display:
            flex;

        align-items:
            center;

        gap:
            6px;

        color:
            var(--muted);

        font-size:
            11px;

        margin-top:
            7px;

    }

    .location i {

        color:
            var(--primary);

    }

    .description {

        color:
            var(--muted);

        font-size:
            11px;

        margin-top:
            12px;

        min-height:
            34px;

        display:
            -webkit-box;

        -webkit-line-clamp:
            2;

        -webkit-box-orient:
            vertical;

        overflow:
            hidden;

    }

    .hotel-contact { display: flex; flex-wrap: wrap; gap: 7px; margin-top: 11px; }
    .hotel-contact a, .hotel-contact span { display: inline-flex; align-items: center; gap: 5px; padding: 6px 8px; border-radius: 8px; color: var(--ink-2); background: var(--surface-2); font-size: 8px; font-weight: 700; }
    .hotel-contact i { color: var(--primary); }

    .hotel-info {

        display:
            grid;

        grid-template-columns:
            1fr 1fr;

        gap:
            8px;

        margin-top:
            15px;

    }

    .info-item {

        padding:
            9px;

        border-radius:
            10px;

        background:
            var(--surface-2);

        font-size:
            10px;

        color:
            var(--muted);

    }

    .info-item strong {

        display:
            block;

        color:
            var(--dark);

        font-size:
            12px;

        margin-top:
            2px;

    }

    .hotel-footer {

        display:
            flex;

        justify-content:
            space-between;

        align-items:
            center;

        gap:
            10px;

        margin-top:
            16px;

        padding-top:
            14px;

        border-top:
            1px solid var(--border);

    }

    .price-label {

        color:
            var(--muted);

        font-size:
            9px;

    }

    .price {

        color:
            var(--primary);

        font-size:
            18px;

        font-weight:
            800;

    }

    .price small {

        color:
            var(--muted);

        font-size:
            9px;

        font-weight:
            500;

    }

    .view-rooms {

        display:
            inline-flex;

        align-items:
            center;

        justify-content:
            center;

        gap:
            7px;

        background:
            var(--primary);

        color:
            white;

        padding:
            10px 14px;

        border-radius:
            10px;

        font-size:
            10px;

        font-weight:
            800;

        transition:
            .2s;

    }

    .view-rooms:hover {

        background:
            var(--primary-dark);

        transform:
            translateY(-1px);

    }

    /* =====================================================
       EMPTY
    ===================================================== */

    .empty {

        grid-column:
            1 / -1;

        background:
            var(--surface);

        border:
            1px solid var(--border);

        border-radius:
            20px;

        padding:
            60px 20px;

        text-align:
            center;

        box-shadow:
            var(--shadow);

    }

    .empty-icon {

        width:
            65px;

        height:
            65px;

        margin:
            0 auto 15px;

        display:
            flex;

        align-items:
            center;

        justify-content:
            center;

        border-radius:
            50%;

        background:
            var(--surface-3);

        color:
            var(--primary);

        font-size:
            25px;

    }

    .empty h3 {

        font-size:
            18px;

    }

    .empty p {

        color:
            var(--muted);

        font-size:
            12px;

        margin:
            7px 0 20px;

    }

    /* =====================================================
       PAGINATION
    ===================================================== */

    .pagination {

        display:
            flex;

        align-items:
            center;

        justify-content:
            center;

        gap:
            7px;

        margin-top:
            35px;

        flex-wrap:
            wrap;

    }

    .page-link {

        min-width:
            38px;

        height:
            38px;

        display:
            flex;

        align-items:
            center;

        justify-content:
            center;

        border:
            1px solid var(--border);

        border-radius:
            10px;

        background:
            var(--surface);

        color:
            var(--dark);

        font-size:
            11px;

        font-weight:
            700;

    }

    .page-link:hover,
    .page-link.active {

        background:
            var(--primary);

        color:
            white;

        border-color:
            var(--primary);

    }

    /* =====================================================
       FOOTER
    ===================================================== */

    footer {

        background:
            #0f172a;

        color:
            white;

        padding:
            45px 0 20px;

    }

    .footer-grid {

        display:
            grid;

        grid-template-columns:
            2fr 1fr 1fr 1fr;

        gap:
            30px;

    }

    .footer h3 {

        font-size:
            20px;

        margin-bottom:
            10px;

    }

    .footer h4 {

        font-size:
            12px;

        margin-bottom:
            13px;

    }

    .footer p,
    .footer li {

        color:
            #94a3b8;

        font-size:
            11px;

    }

    .footer ul {

        list-style:
            none;

    }

    .footer li {

        margin-bottom:
            8px;

    }

    .footer li a:hover {

        color:
            white;

    }

    .footer-bottom {

        margin-top:
            30px;

        padding-top:
            18px;

        border-top:
            1px solid rgba(255, 255, 255, .1);

        text-align:
            center;

        color:
            #64748b;

        font-size:
            10px;

    }

    /* =====================================================
       RESPONSIVE
    ===================================================== */

    @media(max-width:1050px) {

        .hotel-grid {

            grid-template-columns:
                repeat(2, 1fr);

        }

        .filter-form {

            grid-template-columns:
                1.5fr 1fr 1fr;

        }

        .filter-btn {

            grid-column:
                1 / -1;

            padding:
                14px;

        }

    }

    @media(max-width:800px) {

        .nav-links {

            display:
                none;

        }

        .mobile-menu-btn { display: grid; }
        .nav-tools .icon-btn:first-child { display: none; }
        .profile-info { display: none; }

        .page-header-content {

            align-items:
                flex-start;

            flex-direction:
                column;

        }

        .hotel-count {

            width:
                100%;

        }

        .filter-form {

            grid-template-columns:
                1fr 1fr;

        }

        .filter-btn {

            grid-column:
                1 / -1;

        }

        .footer-grid {

            grid-template-columns:
                1fr 1fr;

        }

    }

    @media(max-width:600px) {

        .container {

            width:
                min(100% - 24px,
                    1240px);

        }

        .nav-inner {

            min-height:
                68px;

        }

        .profile-name {

            display:
                none;

        }

        .page-header {

            padding:
                35px 0;

        }

        .page-header h1 {

            font-size:
                31px;

        }

        .filter-card {

            padding:
                12px;

        }

        .filter-form {

            grid-template-columns:
                1fr;

        }

        .filter-btn {

            grid-column:
                auto;

        }

        .results-header {

            align-items:
                flex-start;

            flex-direction:
                column;

        }

        .hotel-grid {

            grid-template-columns:
                1fr;

        }

        .hotel-image {

            height:
                230px;

        }

        .hotel-footer {

            align-items:
                stretch;

            flex-direction:
                column;

        }

        .view-rooms {

            width:
                100%;

        }

        .footer-grid {

            grid-template-columns:
                1fr;

        }

    }
    </style>

<link rel="stylesheet" href="../assets/css/user-modern.css">
<script src="../assets/js/user-modern.js" defer></script>
</head>

<body>

    <?php
    require_once dirname(__DIR__) . "/includes/user-header.php";
    ?>


    <!-- =====================================================
     PAGE HEADER
===================================================== -->

    <section class="page-header">

        <div class="container">

            <div class="breadcrumb">

                <a href="dashboard.php">
                    Home
                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>
                    Hotels
                </span>

            </div>


            <div class="page-header-content">

                <div>

                    <h1>
                        Explore Hotels
                    </h1>

                    <p>
                        Discover comfortable hotels and find
                        the perfect place for your next stay.
                    </p>

                </div>


                <div class="hotel-count">

                    <strong>
                        <?= number_format($totalHotels) ?>
                    </strong>

                    <span>
                        Active Hotels
                    </span>

                </div>

            </div>

        </div>

    </section>


    <!-- =====================================================
     FILTER
===================================================== -->

    <div class="container">

        <div class="filter-card">

            <form method="GET" action="hotels.php" class="filter-form">

                <!-- SEARCH -->

                <div class="input-box">

                    <i class="fa-solid fa-magnifying-glass"></i>

                    <input type="text" name="search" value="<?= e($search) ?>"
                        placeholder="Search hotel, city or location...">

                </div>


                <!-- CITY -->

                <div class="input-box">

                    <i class="fa-solid fa-location-dot"></i>

                    <select name="city">

                        <option value="">
                            All Cities
                        </option>

                        <?php foreach ($cities as $cityName): ?>

                        <option value="<?= e($cityName) ?>" <?= $city === $cityName
                                ? "selected"
                                : "" ?>>

                            <?= e($cityName) ?>

                        </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- SORT -->

                <div class="input-box">

                    <i class="fa-solid fa-arrow-down-wide-short"></i>

                    <select name="sort">

                        <option value="newest" <?= $sort === "newest"
                            ? "selected"
                            : "" ?>>
                            Newest
                        </option>

                        <option value="name" <?= $sort === "name"
                            ? "selected"
                            : "" ?>>
                            Name A-Z
                        </option>

                        <option value="price_low" <?= $sort === "price_low"
                            ? "selected"
                            : "" ?>>
                            Lowest Price
                        </option>

                        <option value="price_high" <?= $sort === "price_high"
                            ? "selected"
                            : "" ?>>
                            Highest Price
                        </option>

                        <option value="rooms" <?= $sort === "rooms"
                            ? "selected"
                            : "" ?>>
                            Most Rooms
                        </option>

                    </select>

                </div>


                <!-- BUTTON -->

                <button type="submit" class="filter-btn">

                    <i class="fa-solid fa-filter"></i>

                    Search

                </button>

            </form>


            <?php if (
            $search !== ""
            || $city !== ""
            || $sort !== "newest"
        ): ?>

            <a href="hotels.php" class="clear-btn">

                <i class="fa-solid fa-xmark"></i>

                Clear Filters

            </a>

            <?php endif; ?>

        </div>

    </div>


    <!-- =====================================================
     MAIN
===================================================== -->

    <main>

        <div class="container">

            <div class="results-header">

                <div>

                    <h2>
                        <?= $search !== ""
                        ? "Search Results"
                        : "All Hotels" ?>
                    </h2>

                    <p>

                        <?php if ($search !== ""): ?>

                        Results for
                        <strong>
                            "<?= e($search) ?>"
                        </strong>

                        <?php elseif ($city !== ""): ?>

                        Hotels in
                        <strong>
                            <?= e($city) ?>
                        </strong>

                        <?php else: ?>

                        Choose from our available hotels

                        <?php endif; ?>

                    </p>

                </div>


                <div>

                    <span style="
                    font-size:11px;
                    color:#64748b;
                ">

                        Showing

                        <?= $totalHotels > 0
                        ? $offset + 1
                        : 0 ?>

                        -

                        <?= min(
                        $offset + $perPage,
                        $totalHotels
                    ) ?>

                        of
                        <?= $totalHotels ?>

                    </span>

                </div>

            </div>


            <!-- =================================================
             HOTEL GRID
        ================================================= -->

            <div class="hotel-grid">

                <?php if (empty($hotels)): ?>

                <div class="empty">

                    <div class="empty-icon">

                        <i class="fa-solid fa-hotel"></i>

                    </div>

                    <h3>
                        No Hotels Found
                    </h3>

                    <p>
                        We couldn't find any hotels
                        matching your search.
                    </p>

                    <a href="hotels.php" class="view-rooms" style="
                            display:inline-flex;
                            width:auto;
                        ">

                        View All Hotels

                    </a>

                </div>

                <?php else: ?>


                <?php foreach (
                    $hotels
                    as $index => $hotel
                ): ?>

                <?php

                    $image = hotelImageUrl($hotel["image"] ?? null);

                    $price =
                        $hotel["starting_price"] !== null
                            ? (float)$hotel["starting_price"]
                            : 0;

                    $roomCount =
                        (int)(
                            $hotel["room_count"]
                            ?? 0
                        );

                    $availableRooms =
                        (int)(
                            $hotel["available_rooms"]
                            ?? 0
                        );

                    $rating = max(0, min(5, (float)($hotel["rating"] ?? 0)));
                    $phone = trim((string)($hotel["phone"] ?? ""));
                    $email = trim((string)($hotel["email"] ?? ""));
                    $website = trim((string)($hotel["website"] ?? ""));
                    $mapUrl = googleMapsUrl(
                        $hotel["address"] ?? null,
                        $hotel["city"] ?? null
                    );
                    $locationParts = array_values(array_unique(array_filter([
                        trim((string)($hotel["address"] ?? "")),
                        trim((string)($hotel["city"] ?? "")),
                    ])));
                    $fullLocation = $locationParts !== []
                        ? implode(", ", $locationParts)
                        : "Location unavailable";

                    ?>

                <article class="hotel-card">

                    <!-- IMAGE -->

                    <div class="hotel-image">

                        <img src="<?= e($image) ?>" alt="<?= e($hotel["name"]) ?>" loading="lazy">


                        <span class="hotel-status">

                            <i class="fa-solid fa-circle"></i>

                            <?= e(ucfirst((string)($hotel["status"] ?? "active"))) ?>

                        </span>


                        <button type="button" class="favorite" onclick="toggleFavorite(this)"
                            aria-label="Favorite hotel">

                            <i class="fa-regular fa-heart"></i>

                        </button>


                        <div class="rating">

                            <i class="fa-solid fa-star"></i>

                            <?= number_format($rating, 1) ?>

                        </div>

                    </div>


                    <!-- BODY -->

                    <div class="hotel-body">

                        <h3 class="hotel-name" title="<?= e($hotel["name"]) ?>">

                            <?= e($hotel["name"]) ?>

                        </h3>


                        <div class="location">

                            <i class="fa-solid fa-location-dot"></i>

                            <span>

                                <?= e($fullLocation) ?>

                            </span>

                        </div>


                        <p class="description">

                            <?= e(
                                    $hotel["description"]
                                    ?: "Comfortable accommodation with modern facilities and excellent service."
                                ) ?>

                        </p>

                        <div class="hotel-contact">
                            <?php if ($phone !== ""): ?>
                            <a href="tel:<?= e($phone) ?>"><i class="fa-solid fa-phone"></i><?= e($phone) ?></a>
                            <?php endif; ?>

                            <?php if ($email !== ""): ?>
                            <a href="mailto:<?= e($email) ?>" title="<?= e($email) ?>"><i class="fa-solid fa-envelope"></i>Email</a>
                            <?php endif; ?>

                            <?php if ($website !== ""): ?>
                            <a href="<?= e($website) ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-globe"></i>Website</a>
                            <?php endif; ?>

                            <?php if ($mapUrl !== ""): ?>
                            <a href="<?= e($mapUrl) ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-map-location-dot"></i>Map</a>
                            <?php endif; ?>
                        </div>


                        <!-- ROOM INFORMATION -->

                        <div class="hotel-info">

                            <div class="info-item">

                                <i class="fa-solid fa-bed"></i>

                                Total Rooms

                                <strong>

                                    <?= $roomCount ?>

                                </strong>

                            </div>


                            <div class="info-item">

                                <i class="fa-solid fa-door-open"></i>

                                Available

                                <strong>

                                    <?= $availableRooms ?>

                                </strong>

                            </div>

                        </div>


                        <!-- FOOTER -->

                        <div class="hotel-footer">

                            <div>

                                <div class="price-label">
                                    Starting from
                                </div>

                                <?php if ($price > 0): ?>

                                <div class="price">

                                    $<?= number_format(
                                                $price,
                                                2
                                            ) ?>

                                    <small>
                                        / night
                                    </small>

                                </div>

                                <?php else: ?>

                                <div class="price">
                                    Contact
                                </div>

                                <?php endif; ?>

                            </div>


                            <a href="rooms.php?hotel_id=<?= (int)$hotel["id"] ?>" class="view-rooms">

                                View Rooms

                                <i class="fa-solid fa-arrow-right"></i>

                            </a>

                        </div>

                    </div>

                </article>

                <?php endforeach; ?>

                <?php endif; ?>

            </div>


            <!-- =================================================
             PAGINATION
        ================================================= -->

            <?php if ($totalPages > 1): ?>

            <div class="pagination">

                <!-- PREVIOUS -->

                <?php if ($page > 1): ?>

                <a href="<?= e(
                            pageUrl(
                                $page - 1,
                                $search,
                                $city,
                                $sort
                            )
                        ) ?>" class="page-link">

                    <i class="fa-solid fa-chevron-left"></i>

                </a>

                <?php endif; ?>


                <!-- PAGE NUMBERS -->

                <?php

                $startPage =
                    max(
                        1,
                        $page - 2
                    );

                $endPage =
                    min(
                        $totalPages,
                        $page + 2
                    );

                for (
                    $i = $startPage;
                    $i <= $endPage;
                    $i++
                ):

                ?>

                <a href="<?= e(
                            pageUrl(
                                $i,
                                $search,
                                $city,
                                $sort
                            )
                        ) ?>" class="page-link <?= $i === $page
                            ? "active"
                            : "" ?>">

                    <?= $i ?>

                </a>

                <?php endfor; ?>


                <!-- NEXT -->

                <?php if ($page < $totalPages): ?>

                <a href="<?= e(
                            pageUrl(
                                $page + 1,
                                $search,
                                $city,
                                $sort
                            )
                        ) ?>" class="page-link">

                    <i class="fa-solid fa-chevron-right"></i>

                </a>

                <?php endif; ?>

            </div>

            <?php endif; ?>

        </div>

    </main>


    <!-- =====================================================
     FOOTER
===================================================== -->

    <footer>

        <div class="container">

            <div class="footer-grid">

                <div>

                    <h3>
                        We Booking
                    </h3>

                    <p>
                        Explore More. Worry Less.
                        Find comfortable hotels and
                        book your next stay easily.
                    </p>

                </div>


                <div>

                    <h4>
                        Quick Links
                    </h4>

                    <ul>

                        <li>
                            <a href="dashboard.php">
                                Home
                            </a>
                        </li>

                        <li>
                            <a href="hotels.php">
                                Hotels
                            </a>
                        </li>

                        <li>
                            <a href="rooms.php">
                                Rooms
                            </a>
                        </li>

                        <li>
                            <a href="booking.php">
                                Book Now
                            </a>
                        </li>

                    </ul>

                </div>


                <div>

                    <h4>
                        Account
                    </h4>

                    <ul>

                        <li>
                            <a href="reservations.php">
                                My Reservations
                            </a>
                        </li>

                        <li>
                            <a href="profile.php">
                                Profile
                            </a>
                        </li>

                        <li>
                            <a href="../auth/logout.php">
                                Logout
                            </a>
                        </li>

                    </ul>

                </div>


                <div>

                    <h4>
                        Contact
                    </h4>

                    <ul>

                        <li>
                            <i class="fa-solid fa-phone"></i>
                            +855 086232414
                        </li>

                        <li>
                            <i class="fa-solid fa-envelope"></i>
                            support@webooking.com
                        </li>

                        <li>
                            <i class="fa-solid fa-location-dot"></i>
                            Siem Reap, Cambodia
                        </li>

                    </ul>

                </div>

            </div>


            <div class="footer-bottom">

                © <?= date("Y") ?>

                We Booking.

                All rights reserved.

            </div>

        </div>

    </footer>


    <script>
    /*
|--------------------------------------------------------------------------
| FAVORITE
|--------------------------------------------------------------------------
*/

    function toggleFavorite(button) {
        const icon =
            button.querySelector("i");

        if (
            icon.classList.contains(
                "fa-regular"
            )
        ) {

            icon.classList.remove(
                "fa-regular"
            );

            icon.classList.add(
                "fa-solid"
            );

            button.style.background =
                "#fee2e2";

        } else {

            icon.classList.remove(
                "fa-solid"
            );

            icon.classList.add(
                "fa-regular"
            );

            button.style.background =
                "rgba(255,255,255,.96)";

        }
    }


    /*
    |--------------------------------------------------------------------------
    | PREVENT EMPTY SEARCH
    |--------------------------------------------------------------------------
    */

    const form =
        document.querySelector(
            ".filter-form"
        );

    if (form) {

        form.addEventListener(
            "submit",
            function(event) {

                const input =
                    form.querySelector(
                        '[name="search"]'
                    );

                if (
                    input &&
                    input.value.trim() === ""
                ) {

                    input.value = "";

                }

            }
        );

    }

    const mobileMenuBtn = document.getElementById("mobileMenuBtn");
    const mobileMenu = document.getElementById("mobileMenu");

    mobileMenuBtn?.addEventListener("click", function() {
        const isOpen = mobileMenu?.classList.toggle("show") ?? false;
        this.setAttribute("aria-expanded", String(isOpen));
        this.querySelector("i")?.classList.toggle("fa-bars", !isOpen);
        this.querySelector("i")?.classList.toggle("fa-xmark", isOpen);
    });

    document.addEventListener("keydown", function(event) {
        if (event.key === "Escape") {
            mobileMenu?.classList.remove("show");
        }
    });

    document.querySelectorAll(".hotel-image img").forEach(function(image) {
        image.addEventListener("error", function() {
            this.src = "https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=1000&q=80";
        }, { once: true });
    });
    </script>

</body>

</html>
