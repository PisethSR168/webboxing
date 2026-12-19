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
        return "https://images.unsplash.com/photo-1611892440504-42a792e24d32?auto=format&fit=crop&w=900&q=85";
    }
    if (preg_match('~^https?://~i', $image)) {
        return $image;
    }
    return "../uploads/hotels/" . rawurlencode(basename($image));
}

function roomImageUrl(?string $roomImage, ?string $hotelImage): string
{
    $roomImage = trim((string)$roomImage);
    if ($roomImage !== "") {
        if (preg_match('~^https?://~i', $roomImage)) {
            return $roomImage;
        }
        return "../uploads/rooms/" . rawurlencode(basename($roomImage));
    }
    return hotelImageUrl($hotelImage);
}

/*
|--------------------------------------------------------------------------
| USER
|--------------------------------------------------------------------------
*/

$userId = (int)($user["id"] ?? 0);

$userName =
    $user["name"]
    ?? $user["email"]
    ?? "User";

$userInitial = strtoupper(
    substr(
        (string)$userName,
        0,
        1
    )
);

/*
|--------------------------------------------------------------------------
| GET FILTERS
|--------------------------------------------------------------------------
*/

$search = trim(
    (string)($_GET["search"] ?? "")
);

$hotelId = (int)(
    $_GET["hotel_id"] ?? 0
);

$roomType = trim(
    (string)($_GET["room_type"] ?? "")
);

$status = trim(
    (string)($_GET["status"] ?? "")
);

$minPrice = $_GET["min_price"] ?? "";

$maxPrice = $_GET["max_price"] ?? "";

$checkIn = trim(
    (string)($_GET["check_in"] ?? "")
);

$checkOut = trim(
    (string)($_GET["check_out"] ?? "")
);

$adults = max(
    1,
    (int)($_GET["adults"] ?? 1)
);

$children = max(
    0,
    (int)($_GET["children"] ?? 0)
);

$sort = trim(
    (string)($_GET["sort"] ?? "newest")
);

/*
|--------------------------------------------------------------------------
| PAGINATION
|--------------------------------------------------------------------------
*/

$page = max(
    1,
    (int)($_GET["page"] ?? 1)
);

$limit = 9;

$offset =
    ($page - 1) * $limit;

/*
|--------------------------------------------------------------------------
| HOTEL LIST
|--------------------------------------------------------------------------
*/

$hotels = [];

try {

    $stmt = $pdo->query("
        SELECT
            id,
            name,
            city,
            address,
            status
        FROM hotels
        WHERE status = 'active'
        ORDER BY name ASC
    ");

    $hotels =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (PDOException $e) {

    error_log(
        "Rooms hotels: " .
        $e->getMessage()
    );
}

/*
|--------------------------------------------------------------------------
| ROOM TYPES
|--------------------------------------------------------------------------
*/

$roomTypes = [];

try {

    $stmt = $pdo->query("
        SELECT DISTINCT room_type
        FROM rooms
        WHERE room_type IS NOT NULL
          AND room_type <> ''
        ORDER BY room_type ASC
    ");

    $roomTypes =
        $stmt->fetchAll(
            PDO::FETCH_COLUMN
        );

} catch (PDOException $e) {

    error_log(
        "Room types: " .
        $e->getMessage()
    );
}

/*
|--------------------------------------------------------------------------
| ROOM STATUS
|--------------------------------------------------------------------------
*/

$roomStatuses = [];

try {

    $stmt = $pdo->query("
        SELECT DISTINCT status
        FROM rooms
        WHERE status IS NOT NULL
          AND status <> ''
        ORDER BY status ASC
    ");

    $roomStatuses =
        $stmt->fetchAll(
            PDO::FETCH_COLUMN
        );

} catch (PDOException $e) {

    error_log(
        "Room statuses: " .
        $e->getMessage()
    );
}

/*
|--------------------------------------------------------------------------
| BUILD WHERE
|--------------------------------------------------------------------------
*/

$where = [];

$params = [];

/*
|--------------------------------------------------------------------------
| ACTIVE HOTEL ONLY
|--------------------------------------------------------------------------
*/

$where[] = "h.status = 'active'";

/*
|--------------------------------------------------------------------------
| SEARCH
|--------------------------------------------------------------------------
*/

if ($search !== "") {

    $where[] = "
        (
            h.name LIKE :search
            OR h.city LIKE :search
            OR h.address LIKE :search
            OR r.room_number LIKE :search
            OR r.room_type LIKE :search
        )
    ";

    $params["search"] =
        "%" . $search . "%";
}

/*
|--------------------------------------------------------------------------
| HOTEL
|--------------------------------------------------------------------------
*/

if ($hotelId > 0) {

    $where[] =
        "r.hotel_id = :hotel_id";

    $params["hotel_id"] =
        $hotelId;
}

/*
|--------------------------------------------------------------------------
| ROOM TYPE
|--------------------------------------------------------------------------
*/

if ($roomType !== "") {

    $where[] =
        "r.room_type = :room_type";

    $params["room_type"] =
        $roomType;
}

/*
|--------------------------------------------------------------------------
| STATUS
|--------------------------------------------------------------------------
*/

if ($status !== "") {

    $where[] =
        "r.status = :status";

    $params["status"] =
        $status;
}

/*
|--------------------------------------------------------------------------
| MIN PRICE
|--------------------------------------------------------------------------
*/

if (
    $minPrice !== ""
    && is_numeric($minPrice)
) {

    $where[] =
        "r.price >= :min_price";

    $params["min_price"] =
        (float)$minPrice;
}

/*
|--------------------------------------------------------------------------
| MAX PRICE
|--------------------------------------------------------------------------
*/

if (
    $maxPrice !== ""
    && is_numeric($maxPrice)
) {

    $where[] =
        "r.price <= :max_price";

    $params["max_price"] =
        (float)$maxPrice;
}

/*
|--------------------------------------------------------------------------
| CAPACITY
|--------------------------------------------------------------------------
*/

$requiredGuests =
    $adults + $children;

$where[] =
    "r.capacity >= :capacity";

$params["capacity"] =
    $requiredGuests;

/*
|--------------------------------------------------------------------------
| CHECK AVAILABILITY
|--------------------------------------------------------------------------
|
| Exclude rooms that already have an active reservation
| overlapping the selected dates.
|
*/

if (
    $checkIn !== ""
    && $checkOut !== ""
) {

    $where[] = "
        NOT EXISTS (
            SELECT 1
            FROM reservations res
            WHERE res.room_id = r.id
              AND res.status IN (
                  'pending',
                  'confirmed',
                  'checked_in'
              )
              AND res.check_in < :check_out
              AND res.check_out > :check_in
        )
    ";

    $params["check_in"] =
        $checkIn;

    $params["check_out"] =
        $checkOut;
}

/*
|--------------------------------------------------------------------------
| WHERE SQL
|--------------------------------------------------------------------------
*/

$whereSql =
    implode(
        " AND ",
        $where
    );

/*
|--------------------------------------------------------------------------
| SORT
|--------------------------------------------------------------------------
*/

$orderSql = match ($sort) {

    "price_low" =>
        "r.price ASC",

    "price_high" =>
        "r.price DESC",

    "name" =>
        "h.name ASC, r.room_number ASC",

    "capacity" =>
        "r.capacity DESC",

    default =>
        "r.id DESC"
};

/*
|--------------------------------------------------------------------------
| TOTAL ROOMS
|--------------------------------------------------------------------------
*/

$totalRooms = 0;

try {

    $countSql = "
        SELECT COUNT(*)

        FROM rooms r

        INNER JOIN hotels h
            ON h.id = r.hotel_id

        WHERE {$whereSql}
    ";

    $stmt =
        $pdo->prepare(
            $countSql
        );

    $stmt->execute(
        $params
    );

    $totalRooms =
        (int)$stmt->fetchColumn();

} catch (PDOException $e) {

    error_log(
        "Rooms count: " .
        $e->getMessage()
    );
}

/*
|--------------------------------------------------------------------------
| TOTAL PAGES
|--------------------------------------------------------------------------
*/

$totalPages =
    max(
        1,
        (int)ceil(
            $totalRooms / $limit
        )
    );

/*
|--------------------------------------------------------------------------
| ROOMS
|--------------------------------------------------------------------------
*/

$rooms = [];

try {

    $sql = "
        SELECT
            r.id,
            r.hotel_id,
            r.room_number,
            r.room_type,
            r.price,
            r.capacity,
            r.status,
            r.description,
            r.image AS room_image,
            r.created_at,
            r.updated_at,

            h.name AS hotel_name,
            h.city AS hotel_city,
            h.address AS hotel_address,
            h.image AS hotel_image

        FROM rooms r

        INNER JOIN hotels h
            ON h.id = r.hotel_id

        WHERE {$whereSql}

        ORDER BY {$orderSql}

        LIMIT :limit
        OFFSET :offset
    ";

    $stmt =
        $pdo->prepare(
            $sql
        );

    foreach (
        $params
        as $key => $value
    ) {

        if (
            is_int($value)
        ) {

            $stmt->bindValue(
                ":" . $key,
                $value,
                PDO::PARAM_INT
            );

        } elseif (
            is_float($value)
        ) {

            $stmt->bindValue(
                ":" . $key,
                $value
            );

        } else {

            $stmt->bindValue(
                ":" . $key,
                $value,
                PDO::PARAM_STR
            );
        }
    }

    $stmt->bindValue(
        ":limit",
        $limit,
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        ":offset",
        $offset,
        PDO::PARAM_INT
    );

    $stmt->execute();

    $rooms =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (PDOException $e) {

    error_log(
        "Rooms query: " .
        $e->getMessage()
    );
}

/*
|--------------------------------------------------------------------------
| STATISTICS
|--------------------------------------------------------------------------
*/

$totalAvailable = 0;
$totalOccupied = 0;
$totalMaintenance = 0;

try {

    $stmt = $pdo->query("
        SELECT
            SUM(
                CASE
                    WHEN status = 'available'
                    THEN 1
                    ELSE 0
                END
            ) AS available_rooms,

            SUM(
                CASE
                    WHEN status = 'occupied'
                    THEN 1
                    ELSE 0
                END
            ) AS occupied_rooms,

            SUM(
                CASE
                    WHEN status = 'maintenance'
                    THEN 1
                    ELSE 0
                END
            ) AS maintenance_rooms

        FROM rooms
    ");

    $stats =
        $stmt->fetch(
            PDO::FETCH_ASSOC
        );

    $totalAvailable =
        (int)($stats["available_rooms"] ?? 0);

    $totalOccupied =
        (int)($stats["occupied_rooms"] ?? 0);

    $totalMaintenance =
        (int)($stats["maintenance_rooms"] ?? 0);

} catch (PDOException $e) {

    error_log(
        "Room statistics: " .
        $e->getMessage()
    );
}

/*
|--------------------------------------------------------------------------
| ROOM IMAGE
|--------------------------------------------------------------------------
*/

$roomImages = [

    "https://images.unsplash.com/photo-1611892440504-42a792e24d32?auto=format&fit=crop&w=900&q=85",

    "https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?auto=format&fit=crop&w=900&q=85",

    "https://images.unsplash.com/photo-1590490360182-c33d57733427?auto=format&fit=crop&w=900&q=85",

    "https://images.unsplash.com/photo-1566665797739-1674de7a421a?auto=format&fit=crop&w=900&q=85",

    "https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=900&q=85",

    "https://images.unsplash.com/photo-1578683010236-d716f9a3f461?auto=format&fit=crop&w=900&q=85"
];

/*
|--------------------------------------------------------------------------
| QUERY STRING HELPER
|--------------------------------------------------------------------------
*/

function buildQuery(
    array $extra = []
): string {

    $query =
        $_GET;

    unset(
        $query["page"]
    );

    $query =
        array_merge(
            $query,
            $extra
        );

    return http_build_query(
        $query
    );
}

?>
<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        We Booking - Rooms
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
        --white: #fff;

        --border: var(--line);

        --green: #16a34a;
        --orange: #f97316;
        --red: #dc2626;

        --shadow:
            0 10px 35px rgba(15, 23, 42, .07);

        --radius: 20px;
    }

    * {
        box-sizing: border-box;
        margin: 0;
        padding: 0;
    }

    body {

        font-family:
            'Plus Jakarta Sans',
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
            999;

        background:
            rgba(255, 255, 255, .94);

        backdrop-filter:
            blur(15px);

        border-bottom:
            1px solid var(--border);
    }

    .nav-inner {

        height:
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

        font-size:
            21px;

        font-weight:
            800;
    }

    .logo-icon {

        width:
            42px;

        height:
            42px;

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

        border-radius:
            13px;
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

        color:
            var(--muted);

        font-size:
            13px;

        font-weight:
            700;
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

        padding:
            5px 12px 5px 5px;

        border:
            1px solid var(--border);

        border-radius:
            50px;

        background:
            var(--surface);
    }

    .avatar {

        width:
            38px;

        height:
            38px;

        display:
            flex;

        align-items:
            center;

        justify-content:
            center;

        border-radius:
            50%;

        background:
            var(--primary);

        color:
            white;

        font-weight:
            800;
    }

    .profile-name {

        max-width:
            120px;

        overflow:
            hidden;

        text-overflow:
            ellipsis;

        white-space:
            nowrap;

        font-size:
            12px;

        font-weight:
            700;
    }

    /* =====================================================
PAGE HEADER
===================================================== */

    .page-header {

        padding:
            55px 0 75px;

        background:
            linear-gradient(135deg,
                #eff6ff,
                #dbeafe);
    }

    .page-header-inner {

        display:
            flex;

        align-items:
            center;

        justify-content:
            space-between;

        gap:
            30px;
    }

    .page-title {

        font-size:
            clamp(32px,
                5vw,
                48px);

        line-height:
            1.1;

        font-weight:
            800;

        letter-spacing:
            -1.5px;
    }

    .page-title span {

        color:
            var(--primary);
    }

    .page-description {

        max-width:
            600px;

        margin-top:
            13px;

        color:
            var(--muted);

        font-size:
            14px;
    }

    .header-icon {

        width:
            120px;

        height:
            120px;

        border-radius:
            35px;

        display:
            flex;

        align-items:
            center;

        justify-content:
            center;

        background:
            var(--surface);

        color:
            var(--primary);

        box-shadow:
            var(--shadow);

        font-size:
            50px;
    }

    /* =====================================================
FILTER
===================================================== */

    .filter-card {

        margin-top:
            -42px;

        position:
            relative;

        z-index:
            10;

        background:
            var(--surface);

        padding:
            22px;

        border-radius:
            22px;

        box-shadow:
            0 15px 45px rgba(15, 23, 42, .12);
    }

    .filter-form {

        display:
            grid;

        grid-template-columns:
            1.5fr 1fr 1fr 1fr 1fr auto;

        gap:
            10px;
    }

    .form-group {

        min-width:
            0;

        padding:
            10px 13px;

        background:
            var(--surface-2);

        border:
            1px solid var(--border);

        border-radius:
            12px;
    }

    .form-group label {

        display:
            block;

        margin-bottom:
            3px;

        color:
            var(--muted);

        font-size:
            10px;

        font-weight:
            700;
    }

    .form-group input,
    .form-group select {

        width:
            100%;

        border:
            none;

        outline:
            none;

        background:
            transparent;

        color:
            var(--dark);

        font-size:
            12px;

        font-weight:
            700;
    }

    .filter-buttons {

        display:
            flex;

        gap:
            8px;
    }

    .btn {

        display:
            inline-flex;

        align-items:
            center;

        justify-content:
            center;

        gap:
            7px;

        border:
            none;

        border-radius:
            12px;

        padding:
            12px 18px;

        font-size:
            12px;

        font-weight:
            800;

        cursor:
            pointer;

        transition:
            .2s;
    }

    .btn-primary {

        color:
            white;

        background:
            var(--primary);
    }

    .btn-primary:hover {

        background:
            var(--primary-dark);

        transform:
            translateY(-2px);
    }

    .btn-light {

        background:
            var(--surface-2);

        color:
            var(--dark);
    }

    /* =====================================================
DATE FILTER
===================================================== */

    .date-row {

        display:
            grid;

        grid-template-columns:
            1fr 1fr;

        gap:
            10px;

        margin-top:
            10px;
    }

    /* =====================================================
STATS
===================================================== */

    .stats {

        display:
            grid;

        grid-template-columns:
            repeat(3, 1fr);

        gap:
            15px;

        margin:
            35px 0;
    }

    .stat {

        display:
            flex;

        align-items:
            center;

        gap:
            14px;

        background:
            var(--surface);

        padding:
            18px;

        border-radius:
            18px;

        box-shadow:
            var(--shadow);
    }

    .stat-icon {

        width:
            48px;

        height:
            48px;

        display:
            flex;

        align-items:
            center;

        justify-content:
            center;

        border-radius:
            14px;

        background:
            var(--surface-3);

        color:
            var(--primary);
    }

    .stat-number {

        font-size:
            21px;

        font-weight:
            800;
    }

    .stat-label {

        color:
            var(--muted);

        font-size:
            10px;
    }

    /* =====================================================
ROOM HEADER
===================================================== */

    .rooms-header {

        display:
            flex;

        align-items:
            center;

        justify-content:
            space-between;

        gap:
            20px;

        margin:
            45px 0 20px;
    }

    .rooms-header h2 {

        font-size:
            25px;

        font-weight:
            800;
    }

    .result-count {

        color:
            var(--muted);

        font-size:
            12px;
    }

    .sort-box select {

        border:
            1px solid var(--border);

        background:
            var(--surface);

        padding:
            10px 13px;

        border-radius:
            10px;

        outline:
            none;

        font-size:
            11px;

        font-weight:
            700;
    }

    /* =====================================================
ROOM GRID
===================================================== */

    .room-grid {

        display:
            grid;

        grid-template-columns:
            repeat(3, 1fr);

        gap:
            22px;
    }

    .room-card {

        overflow:
            hidden;

        background:
            var(--surface);

        border-radius:
            20px;

        box-shadow:
            var(--shadow);

        transition:
            .3s;
    }

    .room-card:hover {

        transform:
            translateY(-5px);

        box-shadow:
            0 20px 45px rgba(15, 23, 42, .12);
    }

    .room-image {

        height:
            215px;

        position:
            relative;

        overflow:
            hidden;
    }

    .room-image img {

        width:
            100%;

        height:
            100%;

        object-fit:
            cover;

        transition:
            .4s;
    }

    .room-card:hover .room-image img {

        transform:
            scale(1.05);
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

        display:
            flex;

        align-items:
            center;

        justify-content:
            center;

        border:
            none;

        border-radius:
            50%;

        background:
            var(--surface);

        color:
            var(--red);

        cursor:
            pointer;
    }

    .room-status {

        position:
            absolute;

        left:
            13px;

        bottom:
            13px;

        padding:
            6px 11px;

        border-radius:
            50px;

        background:
            var(--surface);

        font-size:
            10px;

        font-weight:
            800;
    }

    .status-available {

        color:
            var(--green);
    }

    .status-occupied {

        color:
            var(--red);
    }

    .status-maintenance {

        color:
            var(--orange);
    }

    .room-body {

        padding:
            18px;
    }

    .hotel-name {

        color:
            var(--primary);

        font-size:
            11px;

        font-weight:
            800;

        margin-bottom:
            5px;
    }

    .room-title {

        font-size:
            18px;

        font-weight:
            800;

        margin-bottom:
            6px;
    }

    .room-location {

        color:
            var(--muted);

        font-size:
            11px;

        margin-bottom:
            12px;
    }

    .room-description {

        height:
            38px;

        overflow:
            hidden;

        color:
            var(--muted);

        font-size:
            11px;

        line-height:
            1.7;
    }

    .room-features {

        display:
            flex;

        flex-wrap:
            wrap;

        gap:
            7px;

        margin:
            14px 0;
    }

    .room-feature {

        padding:
            5px 8px;

        background:
            var(--surface-2);

        border-radius:
            7px;

        color:
            var(--ink-2);

        font-size:
            9px;

        font-weight:
            700;
    }

    .room-footer {

        display:
            flex;

        align-items:
            center;

        justify-content:
            space-between;

        gap:
            10px;

        padding-top:
            14px;

        border-top:
            1px solid var(--border);
    }

    .room-price {

        color:
            var(--primary);

        font-size:
            18px;

        font-weight:
            800;
    }

    .room-price small {

        color:
            var(--muted);

        font-size:
            9px;

        font-weight:
            500;
    }

    .room-actions {

        display:
            flex;

        gap:
            7px;
    }

    .view-btn,
    .book-btn {

        padding:
            9px 12px;

        border-radius:
            9px;

        font-size:
            10px;

        font-weight:
            800;
    }

    .view-btn {

        color:
            var(--primary);

        background:
            var(--surface-3);
    }

    .book-btn {

        color:
            white;

        background:
            var(--primary);
    }

    /* =====================================================
EMPTY
===================================================== */

    .empty {

        grid-column:
            1 / -1;

        padding:
            60px 20px;

        text-align:
            center;

        background:
            var(--surface);

        border-radius:
            20px;

        box-shadow:
            var(--shadow);
    }

    .empty i {

        color:
            #94a3b8;

        font-size:
            45px;

        margin-bottom:
            12px;
    }

    .empty h3 {

        margin-bottom:
            5px;
    }

    .empty p {

        color:
            var(--muted);

        font-size:
            12px;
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

        margin:
            40px 0 70px;

        flex-wrap:
            wrap;
    }

    .pagination a {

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
            9px;

        background:
            var(--surface);

        color:
            var(--dark);

        font-size:
            11px;

        font-weight:
            800;
    }

    .pagination a:hover,
    .pagination a.active {

        background:
            var(--primary);

        border-color:
            var(--primary);

        color:
            white;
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
            50px 0 25px;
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

        margin-bottom:
            10px;
    }

    .footer h4 {

        font-size:
            13px;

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

    .footer-bottom {

        margin-top:
            35px;

        padding-top:
            20px;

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

    @media(max-width:1100px) {

        .filter-form {

            grid-template-columns:
                repeat(3, 1fr);
        }

        .room-grid {

            grid-template-columns:
                repeat(2, 1fr);
        }

    }

    @media(max-width:800px) {

        .nav-links {

            display:
                none;
        }

        .page-header-inner {

            flex-direction:
                column;

            align-items:
                flex-start;
        }

        .header-icon {

            display:
                none;
        }

        .filter-form {

            grid-template-columns:
                repeat(2, 1fr);
        }

        .stats {

            grid-template-columns:
                1fr;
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

            height:
                68px;
        }

        .profile-name {

            display:
                none;
        }

        .page-header {

            padding:
                40px 0 65px;
        }

        .filter-card {

            padding:
                15px;
        }

        .filter-form {

            grid-template-columns:
                1fr;
        }

        .date-row {

            grid-template-columns:
                1fr;
        }

        .rooms-header {

            align-items:
                flex-start;

            flex-direction:
                column;
        }

        .sort-box {

            width:
                100%;
        }

        .sort-box select {

            width:
                100%;
        }

        .room-grid {

            grid-template-columns:
                1fr;
        }

        .room-image {

            height:
                220px;
        }

        .room-footer {

            align-items:
                flex-start;

            flex-direction:
                column;
        }

        .room-actions {

            width:
                100%;
        }

        .view-btn,
        .book-btn {

            flex:
                1;

            text-align:
                center;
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
HEADER
===================================================== -->

    <section class="page-header">

        <div class="container page-header-inner">

            <div>

                <h1 class="page-title">

                    Find Your
                    <span>Perfect Room</span>

                </h1>

                <p class="page-description">

                    Browse rooms directly from our hotel database.
                    Choose your hotel, room type, price and preferred
                    dates to find an available room.

                </p>

            </div>

            <div class="header-icon">

                <i class="fa-solid fa-bed"></i>

            </div>

        </div>

    </section>


    <!-- =====================================================
FILTER
===================================================== -->

    <main class="container">

        <div class="filter-card">

            <form method="GET" action="rooms.php" class="filter-form">

                <!-- SEARCH -->

                <div class="form-group">

                    <label>

                        <i class="fa-solid fa-magnifying-glass"></i>

                        Search

                    </label>

                    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Hotel, city, room...">

                </div>


                <!-- HOTEL -->

                <div class="form-group">

                    <label>

                        <i class="fa-solid fa-hotel"></i>

                        Hotel

                    </label>

                    <select name="hotel_id">

                        <option value="0">

                            All Hotels

                        </option>

                        <?php foreach ($hotels as $hotel): ?>

                        <option value="<?= (int)$hotel["id"] ?>" <?= $hotelId === (int)$hotel["id"]
        ? "selected"
        : "" ?>>

                            <?= e($hotel["name"]) ?>

                        </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- ROOM TYPE -->

                <div class="form-group">

                    <label>

                        <i class="fa-solid fa-bed"></i>

                        Room Type

                    </label>

                    <select name="room_type">

                        <option value="">

                            All Types

                        </option>

                        <?php foreach ($roomTypes as $type): ?>

                        <option value="<?= e($type) ?>" <?= $roomType === $type
        ? "selected"
        : "" ?>>

                            <?= e($type) ?>

                        </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- STATUS -->

                <div class="form-group">

                    <label>

                        <i class="fa-solid fa-circle-check"></i>

                        Status

                    </label>

                    <select name="status">

                        <option value="">

                            All Status

                        </option>

                        <?php foreach ($roomStatuses as $roomStatus): ?>

                        <option value="<?= e($roomStatus) ?>" <?= $status === $roomStatus
        ? "selected"
        : "" ?>>

                            <?= e(
    ucfirst(
        str_replace(
            "_",
            " ",
            $roomStatus
        )
    )
) ?>

                        </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- MIN PRICE -->

                <div class="form-group">

                    <label>
                        Min Price
                    </label>

                    <input type="number" name="min_price" min="0" step="0.01" value="<?= e($minPrice) ?>"
                        placeholder="$ Min">

                </div>


                <!-- MAX PRICE -->

                <div class="form-group">

                    <label>
                        Max Price
                    </label>

                    <input type="number" name="max_price" min="0" step="0.01" value="<?= e($maxPrice) ?>"
                        placeholder="$ Max">

                </div>


                <!-- DATES -->

                <div class="date-row">

                    <div class="form-group">

                        <label>
                            Check-in
                        </label>

                        <input type="date" name="check_in" value="<?= e($checkIn) ?>">

                    </div>

                    <div class="form-group">

                        <label>
                            Check-out
                        </label>

                        <input type="date" name="check_out" value="<?= e($checkOut) ?>">

                    </div>

                </div>


                <!-- GUESTS -->

                <div class="date-row">

                    <div class="form-group">

                        <label>
                            Adults
                        </label>

                        <select name="adults">

                            <?php for ($i = 1; $i <= 10; $i++): ?>

                            <option value="<?= $i ?>" <?= $adults === $i
        ? "selected"
        : "" ?>>

                                <?= $i ?>

                            </option>

                            <?php endfor; ?>

                        </select>

                    </div>

                    <div class="form-group">

                        <label>
                            Children
                        </label>

                        <select name="children">

                            <?php for ($i = 0; $i <= 6; $i++): ?>

                            <option value="<?= $i ?>" <?= $children === $i
        ? "selected"
        : "" ?>>

                                <?= $i ?>

                            </option>

                            <?php endfor; ?>

                        </select>

                    </div>

                </div>


                <!-- BUTTONS -->

                <div class="filter-buttons">

                    <button type="submit" class="btn btn-primary">

                        <i class="fa-solid fa-filter"></i>

                        Filter

                    </button>

                    <a href="rooms.php" class="btn btn-light">

                        <i class="fa-solid fa-rotate-left"></i>

                        Reset

                    </a>

                </div>

            </form>

        </div>


        <!-- =====================================================
STATS
===================================================== -->

        <div class="stats">

            <div class="stat">

                <div class="stat-icon">

                    <i class="fa-solid fa-door-open"></i>

                </div>

                <div>

                    <div class="stat-number">

                        <?= $totalAvailable ?>

                    </div>

                    <div class="stat-label">

                        Available Rooms

                    </div>

                </div>

            </div>


            <div class="stat">

                <div class="stat-icon">

                    <i class="fa-solid fa-bed"></i>

                </div>

                <div>

                    <div class="stat-number">

                        <?= $totalOccupied ?>

                    </div>

                    <div class="stat-label">

                        Occupied Rooms

                    </div>

                </div>

            </div>


            <div class="stat">

                <div class="stat-icon">

                    <i class="fa-solid fa-screwdriver-wrench"></i>

                </div>

                <div>

                    <div class="stat-number">

                        <?= $totalMaintenance ?>

                    </div>

                    <div class="stat-label">

                        Maintenance

                    </div>

                </div>

            </div>

        </div>


        <!-- =====================================================
ROOM HEADER
===================================================== -->

        <div class="rooms-header">

            <div>

                <h2>
                    Available Rooms
                </h2>

                <span class="result-count">

                    <?= number_format($totalRooms) ?>

                    room(s) found

                </span>

            </div>


            <div class="sort-box">

                <form method="GET">

                    <?php foreach ($_GET as $key => $value): ?>

                    <?php if ($key !== "sort" && $key !== "page"): ?>

                    <input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>">

                    <?php endif; ?>

                    <?php endforeach; ?>

                    <select name="sort" onchange="this.form.submit()">

                        <option value="newest" <?= $sort === "newest"
        ? "selected"
        : "" ?>>
                            Newest
                        </option>

                        <option value="price_low" <?= $sort === "price_low"
        ? "selected"
        : "" ?>>
                            Price: Low to High
                        </option>

                        <option value="price_high" <?= $sort === "price_high"
        ? "selected"
        : "" ?>>
                            Price: High to Low
                        </option>

                        <option value="name" <?= $sort === "name"
        ? "selected"
        : "" ?>>
                            Hotel Name
                        </option>

                        <option value="capacity" <?= $sort === "capacity"
        ? "selected"
        : "" ?>>
                            Guest Capacity
                        </option>

                    </select>

                </form>

            </div>

        </div>


        <!-- =====================================================
ROOM GRID
===================================================== -->

        <div class="room-grid">

            <?php if (empty($rooms)): ?>

            <div class="empty">

                <i class="fa-solid fa-bed"></i>

                <h3>
                    No rooms found
                </h3>

                <p>
                    Try changing your search or filter.
                </p>

                <br>

                <a href="rooms.php" class="btn btn-primary">

                    <i class="fa-solid fa-rotate-left"></i>

                    Show All Rooms

                </a>

            </div>

            <?php endif; ?>


            <?php foreach ($rooms as $index => $room): ?>

            <?php

$image = roomImageUrl(
    $room["room_image"] ?? null,
    $room["hotel_image"] ?? null
);

$roomStatus =
    strtolower(
        (string)(
            $room["status"]
            ?? "available"
        )
    );

$statusClass =
    match ($roomStatus) {

        "available" =>
            "status-available",

        "occupied" =>
            "status-occupied",

        "maintenance" =>
            "status-maintenance",

        default =>
            "status-available"
    };

$canBook =
    $roomStatus === "available";

?>

            <article class="room-card">

                <div class="room-image">

                    <img src="<?= e($image) ?>" alt="<?= e(
        $room["room_type"]
        ?: "Hotel Room"
    ) ?>" loading="lazy">

                    <button type="button" class="favorite" onclick="toggleFavorite(this)" aria-label="Favorite">

                        <i class="fa-regular fa-heart"></i>

                    </button>

                    <div class="room-status <?= $statusClass ?>">

                        <i class="fa-solid fa-circle"></i>

                        <?= e(
    ucfirst(
        str_replace(
            "_",
            " ",
            $roomStatus
        )
    )
) ?>

                    </div>

                </div>


                <div class="room-body">

                    <div class="hotel-name">

                        <i class="fa-solid fa-hotel"></i>

                        <?= e(
    $room["hotel_name"]
) ?>

                    </div>


                    <h3 class="room-title">

                        Room
                        <?= e(
    $room["room_number"]
    ?: "-"
) ?>

                        -
                        <?= e(
    $room["room_type"]
    ?: "Standard"
) ?>

                    </h3>


                    <div class="room-location">

                        <i class="fa-solid fa-location-dot"></i>

                        <?= e(
    $room["hotel_city"]
    ?: $room["hotel_address"]
    ?: "Location unavailable"
) ?>

                    </div>


                    <p class="room-description">

                        <?= e(
    $room["description"]
    ?: "Comfortable room with modern facilities for a pleasant stay."
) ?>

                    </p>


                    <div class="room-features">

                        <span class="room-feature">

                            <i class="fa-solid fa-users"></i>

                            <?= (int)$room["capacity"] ?>
                            Guests

                        </span>

                        <span class="room-feature">

                            <i class="fa-solid fa-bed"></i>

                            <?= e(
    $room["room_type"]
    ?: "Room"
) ?>

                        </span>

                        <?php if ($canBook): ?>

                        <span class="room-feature">

                            <i class="fa-solid fa-check"></i>

                            Bookable

                        </span>

                        <?php endif; ?>

                    </div>


                    <div class="room-footer">

                        <div class="room-price">

                            $<?= number_format(
    (float)$room["price"],
    2
) ?>

                            <small>
                                / night
                            </small>

                        </div>


                        <div class="room-actions">

                            <a href="room-details.php?<?= e(http_build_query([
                                "id" => (int)$room["id"],
                                "check_in" => $checkIn,
                                "check_out" => $checkOut,
                                "adults" => $adults,
                                "children" => $children,
                            ])) ?>" class="view-btn">

                                View

                            </a>

                            <?php if ($canBook): ?>

                            <a href="booking.php?room_id=<?= (int)$room["id"] ?>&check_in=<?= e($checkIn) ?>&check_out=<?= e($checkOut) ?>&adults=<?= $adults ?>&children=<?= $children ?>"
                                class="book-btn">

                                Book Now

                            </a>

                            <?php else: ?>

                            <span class="view-btn" title="Room is not available">

                                Unavailable

                            </span>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            </article>

            <?php endforeach; ?>

        </div>


        <!-- =====================================================
PAGINATION
===================================================== -->

        <?php if ($totalPages > 1): ?>

        <div class="pagination">

            <?php if ($page > 1): ?>

            <a href="?<?= e(
        buildQuery([
            "page" => $page - 1
        ])
    ) ?>">

                <i class="fa-solid fa-chevron-left"></i>

            </a>

            <?php endif; ?>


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
    $p = $startPage;
    $p <= $endPage;
    $p++
):

?>

            <a href="?<?= e(
        buildQuery([
            "page" => $p
        ])
    ) ?>" class="<?= $p === $page
        ? "active"
        : "" ?>">

                <?= $p ?>

            </a>

            <?php endfor; ?>


            <?php if ($page < $totalPages): ?>

            <a href="?<?= e(
        buildQuery([
            "page" => $page + 1
        ])
    ) ?>">

                <i class="fa-solid fa-chevron-right"></i>

            </a>

            <?php endif; ?>

        </div>

        <?php endif; ?>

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

                        Find comfortable hotel rooms
                        and book your next stay easily.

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
                                Booking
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
                            Cambodia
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

        } else {

            icon.classList.remove(
                "fa-solid"
            );

            icon.classList.add(
                "fa-regular"
            );

        }

    }


    /*
    |--------------------------------------------------------------------------
    | DATE VALIDATION
    |--------------------------------------------------------------------------
    */

    const filterForm =
        document.querySelector(
            ".filter-form"
        );

    if (filterForm) {

        filterForm.addEventListener(
            "submit",
            function(event) {

                const checkIn =
                    document.querySelector(
                        '[name="check_in"]'
                    ).value;

                const checkOut =
                    document.querySelector(
                        '[name="check_out"]'
                    ).value;

                if (
                    checkIn &&
                    checkOut &&
                    checkOut <= checkIn
                ) {

                    event.preventDefault();

                    alert(
                        "Check-out date must be after check-in date."
                    );

                }

            }
        );

    }


    /*
    |--------------------------------------------------------------------------
    | SET MIN CHECK-OUT DATE
    |--------------------------------------------------------------------------
    */

    const checkInInput =
        document.querySelector(
            '[name="check_in"]'
        );

    const checkOutInput =
        document.querySelector(
            '[name="check_out"]'
        );

    if (
        checkInInput &&
        checkOutInput
    ) {

        function updateCheckoutMin() {

            if (
                checkInInput.value
            ) {

                checkOutInput.min =
                    checkInInput.value;

            }

        }

        checkInInput.addEventListener(
            "change",
            updateCheckoutMin
        );

        updateCheckoutMin();

    }
    </script>

</body>

</html>
