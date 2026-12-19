<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SESSION
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| DATABASE
|--------------------------------------------------------------------------
*/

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
| HELPERS
|--------------------------------------------------------------------------
*/

function e(mixed $value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}

function hotelImageUrl(?string $image): string
{
    $image = trim((string)$image);
    if ($image === "") {
        return "https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=1400&q=85";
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

function bookedDateLabel(string $from, string $to): string
{
    $a = strtotime($from);
    $b = strtotime($to);
    if (!$a || !$b) {
        return $from . " - " . $to;
    }
    $sameYear = date("Y", $a) === date("Y", $b);
    $left = date($sameYear ? "d M" : "d M Y", $a);
    return $left . " - " . date("d M Y", $b);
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

function money(float $amount): string
{
    return "$" . number_format($amount, 2);
}

function statusClass(string $status): string
{
    return match (strtolower(trim($status))) {
        "confirmed"   => "status-confirmed",
        "pending"     => "status-pending",
        "cancelled",
        "canceled"    => "status-cancelled",
        "checked_in"  => "status-checked-in",
        "checked_out" => "status-checked-out",
        default       => "status-default",
    };
}

function paymentClass(string $status): string
{
    return match (strtolower(trim($status))) {
        "paid"      => "payment-paid",
        "pending"   => "payment-pending",
        "failed"    => "payment-failed",
        "cancelled" => "payment-cancelled",
        default     => "payment-unpaid",
    };
}

function formatStatus(string $status): string
{
    return ucfirst(
        str_replace(
            "_",
            " ",
            strtolower(trim($status))
        )
    );
}

/*
|--------------------------------------------------------------------------
| CSRF
|--------------------------------------------------------------------------
*/

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(
        random_bytes(32)
    );
}

$csrfToken = $_SESSION["csrf_token"];

/*
|--------------------------------------------------------------------------
| USER
|--------------------------------------------------------------------------
*/

$userId = (int) (
    $user["id"] ?? 0
);

$userName = trim(
    (string) (
        $user["name"]
        ?? $user["username"]
        ?? $user["email"]
        ?? "User"
    )
);

$userEmail = trim(
    (string) (
        $user["email"]
        ?? ""
    )
);

$userInitial = strtoupper(
    substr($userName, 0, 1)
);

if ($userInitial === "") {
    $userInitial = "U";
}

/*
|--------------------------------------------------------------------------
| SEARCH
|--------------------------------------------------------------------------
*/

$search = trim(
    (string) (
        $_GET["search"] ?? ""
    )
);

$checkIn = trim(
    (string) (
        $_GET["check_in"] ?? ""
    )
);

$checkOut = trim(
    (string) (
        $_GET["check_out"] ?? ""
    )
);

$adults = max(
    1,
    min(
        10,
        (int) (
            $_GET["adults"] ?? 2
        )
    )
);

$children = max(
    0,
    min(
        6,
        (int) (
            $_GET["children"] ?? 0
        )
    )
);

/*
|--------------------------------------------------------------------------
| DATE VALIDATION
|--------------------------------------------------------------------------
*/

$today = date("Y-m-d");

function validDate(string $date): bool
{
    if (
        !preg_match(
            "/^\d{4}-\d{2}-\d{2}$/",
            $date
        )
    ) {
        return false;
    }

    $d = DateTime::createFromFormat(
        "Y-m-d",
        $date
    );

    return $d !== false &&
        $d->format("Y-m-d") === $date;
}

if (
    $checkIn !== "" &&
    !validDate($checkIn)
) {
    $checkIn = "";
}

if (
    $checkOut !== "" &&
    !validDate($checkOut)
) {
    $checkOut = "";
}

/*
|--------------------------------------------------------------------------
| HOTEL IMAGES
|--------------------------------------------------------------------------
*/

$hotelImages = [
    "https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=1400&q=90",
    "https://images.unsplash.com/photo-1551882547-ff40c63fe5fa?auto=format&fit=crop&w=1400&q=90",
    "https://images.unsplash.com/photo-1542314831-068cd1dbfeeb?auto=format&fit=crop&w=1400&q=90",
    "https://images.unsplash.com/photo-1564501049412-61c2a3083791?auto=format&fit=crop&w=1400&q=90",
    "https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?auto=format&fit=crop&w=1400&q=90",
    "https://images.unsplash.com/photo-1578683010236-d716f9a3f461?auto=format&fit=crop&w=1400&q=90",
];

/*
|--------------------------------------------------------------------------
| HOTELS
|--------------------------------------------------------------------------
*/

$hotels = [];

try {

    $stmt = $pdo->query("
        SELECT
            h.id,
            h.name,
            h.address,
            h.city,
            h.phone,
            h.email,
            h.description,
            h.image,
            h.rating,
            h.status,

            COUNT(rm.id) AS room_count,

            MIN(rm.price) AS starting_price

        FROM hotels h

        LEFT JOIN rooms rm
            ON rm.hotel_id = h.id

        WHERE h.status = 'active'

        GROUP BY
            h.id,
            h.name,
            h.address,
            h.city,
            h.phone,
            h.email,
            h.description,
            h.image,
            h.rating,
            h.status

        ORDER BY h.id DESC

        LIMIT 9
    ");

    $hotels = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

} catch (PDOException $e) {

    error_log(
        "Dashboard hotels: " .
        $e->getMessage()
    );
}

/*
|--------------------------------------------------------------------------
| ROOMS + BOOKED DATES
|--------------------------------------------------------------------------
*/

$homeRooms = [];
$roomBookedDates = [];

try {

    $stmt = $pdo->query("
        SELECT
            rm.id,
            rm.room_number,
            rm.room_type,
            rm.price,
            rm.capacity,
            rm.status,
            rm.description,
            rm.image,
            h.id AS hotel_id,
            h.name AS hotel_name,
            h.city AS hotel_city,
            h.address AS hotel_address,
            h.image AS hotel_image,
            h.rating AS hotel_rating
        FROM rooms rm
        INNER JOIN hotels h
            ON h.id = rm.hotel_id
        WHERE h.status = 'active'
            AND rm.status NOT IN ('inactive', 'maintenance')
        ORDER BY rm.id DESC
        LIMIT 9
    ");

    $homeRooms = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($homeRooms) {

        $roomIds = array_map(
            static fn(array $row): int => (int) $row["id"],
            $homeRooms
        );

        $marks = implode(",", array_fill(0, count($roomIds), "?"));

        $stmt = $pdo->prepare("
            SELECT room_id, check_in, check_out, status
            FROM reservations
            WHERE room_id IN ($marks)
                AND status IN ('pending', 'confirmed', 'checked_in')
                AND check_out >= CURDATE()
            ORDER BY check_in ASC
        ");

        $stmt->execute($roomIds);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $roomBookedDates[(int) $row["room_id"]][] = $row;
        }
    }

} catch (PDOException $e) {

    error_log("Dashboard rooms: " . $e->getMessage());
}

/*
|--------------------------------------------------------------------------
| SEARCH HOTELS
|--------------------------------------------------------------------------
*/

$searchHotels = [];

if ($search !== "") {

    try {

        $stmt = $pdo->prepare("
            SELECT
                h.id,
                h.name,
                h.city,
                h.address,
                h.description,
                h.image,
                h.rating,

                COUNT(rm.id) AS room_count,

                MIN(rm.price) AS starting_price

            FROM hotels h

            LEFT JOIN rooms rm
                ON rm.hotel_id = h.id

            WHERE
                h.status = 'active'

                AND (
                    h.name LIKE :search1
                    OR h.city LIKE :search2
                    OR h.address LIKE :search3
                )

            GROUP BY
                h.id,
                h.name,
                h.city,
                h.address,
                h.description,
                h.image,
                h.rating

            ORDER BY h.name ASC

            LIMIT 20
        ");

        $keyword = "%" . $search . "%";

        $stmt->execute([
            ":search1" => $keyword,
            ":search2" => $keyword,
            ":search3" => $keyword,
        ]);

        $searchHotels =
            $stmt->fetchAll(
                PDO::FETCH_ASSOC
            );

    } catch (PDOException $e) {

        error_log(
            "Dashboard search: " .
            $e->getMessage()
        );
    }
}

/*
|--------------------------------------------------------------------------
| RESERVATIONS
|--------------------------------------------------------------------------
*/

$myReservations = [];

try {

    $stmt = $pdo->prepare("
        SELECT
            r.id,
            r.check_in,
            r.check_out,
            r.adults,
            r.children,
            r.total_amount,
            r.status,
            r.created_at,
            r.payment_status,

            h.id AS hotel_id,
            h.name AS hotel_name,
            h.city AS hotel_city,
            h.address AS hotel_address,

            rm.id AS room_id,
            rm.room_number,
            rm.room_type,
            rm.price

        FROM reservations r

        LEFT JOIN rooms rm
            ON rm.id = r.room_id

        LEFT JOIN hotels h
            ON h.id = rm.hotel_id

        WHERE r.user_id = :user_id

        ORDER BY r.id DESC

        LIMIT 8
    ");

    $stmt->execute([
        ":user_id" => $userId
    ]);

    $myReservations =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (PDOException $e) {

    error_log(
        "Dashboard reservations: " .
        $e->getMessage()
    );

    /*
    |--------------------------------------------------------------------------
    | FALLBACK WITHOUT payment_status
    |--------------------------------------------------------------------------
    */

    try {

        $stmt = $pdo->prepare("
            SELECT
                r.id,
                r.check_in,
                r.check_out,
                r.adults,
                r.children,
                r.total_amount,
                r.status,
                r.created_at,

                h.id AS hotel_id,
                h.name AS hotel_name,
                h.city AS hotel_city,
                h.address AS hotel_address,

                rm.id AS room_id,
                rm.room_number,
                rm.room_type,
                rm.price

            FROM reservations r

            LEFT JOIN rooms rm
                ON rm.id = r.room_id

            LEFT JOIN hotels h
                ON h.id = rm.hotel_id

            WHERE r.user_id = :user_id

            ORDER BY r.id DESC

            LIMIT 8
        ");

        $stmt->execute([
            ":user_id" => $userId
        ]);

        $myReservations =
            $stmt->fetchAll(
                PDO::FETCH_ASSOC
            );

        foreach (
            $myReservations
            as &$reservation
        ) {
            $reservation["payment_status"] =
                "unpaid";
        }

        unset($reservation);

    } catch (PDOException $e2) {

        error_log(
            "Dashboard fallback: " .
            $e2->getMessage()
        );
    }
}

/*
|--------------------------------------------------------------------------
| STATISTICS
|--------------------------------------------------------------------------
*/

$totalBookings = 0;
$confirmedBookings = 0;
$pendingBookings = 0;
$cancelledBookings = 0;

try {

    $stmt = $pdo->prepare("
        SELECT

            COUNT(*) AS total_bookings,

            COALESCE(
                SUM(
                    CASE
                        WHEN status = 'confirmed'
                        THEN 1
                        ELSE 0
                    END
                ),
                0
            ) AS confirmed_bookings,

            COALESCE(
                SUM(
                    CASE
                        WHEN status = 'pending'
                        THEN 1
                        ELSE 0
                    END
                ),
                0
            ) AS pending_bookings,

            COALESCE(
                SUM(
                    CASE
                        WHEN status IN (
                            'cancelled',
                            'canceled'
                        )
                        THEN 1
                        ELSE 0
                    END
                ),
                0
            ) AS cancelled_bookings

        FROM reservations

        WHERE user_id = :user_id
    ");

    $stmt->execute([
        ":user_id" => $userId
    ]);

    $stats =
        $stmt->fetch(
            PDO::FETCH_ASSOC
        );

    $totalBookings =
        (int) (
            $stats["total_bookings"]
            ?? 0
        );

    $confirmedBookings =
        (int) (
            $stats["confirmed_bookings"]
            ?? 0
        );

    $pendingBookings =
        (int) (
            $stats["pending_bookings"]
            ?? 0
        );

    $cancelledBookings =
        (int) (
            $stats["cancelled_bookings"]
            ?? 0
        );

} catch (PDOException $e) {

    error_log(
        "Dashboard statistics: " .
        $e->getMessage()
    );
}

/*
|--------------------------------------------------------------------------
| TOTAL SPENT
|--------------------------------------------------------------------------
*/

$totalSpent = 0;

try {

    $stmt = $pdo->prepare("
        SELECT
            COALESCE(
                SUM(total_amount),
                0
            )

        FROM reservations

        WHERE user_id = :user_id

        AND status NOT IN (
            'cancelled',
            'canceled'
        )
    ");

    $stmt->execute([
        ":user_id" => $userId
    ]);

    $totalSpent =
        (float) (
            $stmt->fetchColumn()
            ?: 0
        );

} catch (PDOException $e) {

    error_log(
        "Dashboard spending: " .
        $e->getMessage()
    );
}

/*
|--------------------------------------------------------------------------
| PAYMENT SUMMARY
|--------------------------------------------------------------------------
*/

$paidPayments = 0;
$pendingPayments = 0;
$unpaidPayments = 0;

$paidAmount = 0;
$pendingAmount = 0;
$unpaidAmount = 0;

foreach (
    $myReservations
    as $reservation
) {

    $paymentStatus =
        strtolower(
            trim(
                (string) (
                    $reservation["payment_status"]
                    ?? "unpaid"
                )
            )
        );

    $amount =
        (float) (
            $reservation["total_amount"]
            ?? 0
        );

    if ($paymentStatus === "paid") {

        $paidPayments++;
        $paidAmount += $amount;

    } elseif (
        $paymentStatus === "pending"
    ) {

        $pendingPayments++;
        $pendingAmount += $amount;

    } else {

        $unpaidPayments++;
        $unpaidAmount += $amount;
    }
}

/*
|--------------------------------------------------------------------------
| UPCOMING RESERVATION
|--------------------------------------------------------------------------
*/

$upcomingReservation = null;

foreach (
    $myReservations
    as $reservation
) {

    $status =
        strtolower(
            trim(
                (string) (
                    $reservation["status"]
                    ?? ""
                )
            )
        );

    $start =
        strtotime(
            (string) (
                $reservation["check_in"]
                ?? ""
            )
        );

    if (
        $start !== false &&
        $start >= strtotime($today) &&
        !in_array(
            $status,
            [
                "cancelled",
                "canceled"
            ],
            true
        )
    ) {

        $upcomingReservation =
            $reservation;

        break;
    }
}

/*
|--------------------------------------------------------------------------
| HOTEL COUNT
|--------------------------------------------------------------------------
*/

$totalHotels =
    count($hotels);

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="theme-color" content="#2563eb">

    <meta name="description" content="We Booking modern hotel booking dashboard">

    <title>
        We Booking | Dashboard
    </title>

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
    /* ==========================================================================
   ROOT
========================================================================== */

    :root {

        --primary: #2563eb;
        --primary-dark: #1d4ed8;
        --primary-soft: #eff6ff;

        --green: #16a34a;
        --green-soft: #f0fdf4;

        --orange: #f97316;
        --orange-soft: #fff7ed;

        --yellow: #d97706;
        --yellow-soft: #fffbeb;

        --red: #dc2626;
        --red-soft: #fef2f2;

        --purple: #7c3aed;
        --purple-soft: #f5f3ff;

        --cyan: #0891b2;
        --cyan-soft: #ecfeff;

        --dark: #0f172a;
        --dark-2: #1e293b;

        --muted: #64748b;
        --muted-light: #94a3b8;

        --light: #f8fafc;
        --white: #ffffff;

        --border: var(--line);
        --border-light: #eef2f7;

        --radius-sm: 10px;
        --radius-md: 14px;
        --radius-lg: 20px;
        --radius-xl: 28px;

        --shadow-sm:
            0 4px 16px rgba(15, 23, 42, .05);

        --shadow:
            0 10px 35px rgba(15, 23, 42, .08);

        --shadow-lg:
            0 25px 70px rgba(15, 23, 42, .15);

        --transition:
            .25s ease;
    }

    body.dark {

        --dark: #f8fafc;
        --dark-2: #e2e8f0;

        --muted: #94a3b8;

        --light: #0f172a;
        --white: #111827;

        --border: #263244;
        --border-light: #1e293b;

        --primary-soft: #172554;

        --green-soft: #052e16;
        --orange-soft: #431407;
        --yellow-soft: #422006;
        --red-soft: #450a0a;
        --purple-soft: #2e1065;
        --cyan-soft: #083344;
    }


    /* ==========================================================================
   RESET
========================================================================== */

    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }

    html {
        scroll-behavior: smooth;
    }

    body {

        min-height: 100vh;

        font-family:
            "Plus Jakarta Sans",
            sans-serif;

        color: var(--dark);

        background: var(--light);

        line-height: 1.5;

        transition:
            background .3s ease,
            color .3s ease;

        -webkit-font-smoothing: antialiased;
    }

    body.menu-open {
        overflow: hidden;
    }

    a {
        color: inherit;
        text-decoration: none;
    }

    button,
    input,
    select {
        font-family: inherit;
    }

    button {
        cursor: pointer;
    }

    img {
        display: block;
        max-width: 100%;
    }

    ::selection {
        color: white;
        background: var(--primary);
    }


    /* ==========================================================================
   CONTAINER
========================================================================== */

    .container {

        width:
            min(1240px,
                calc(100% - 40px));

        margin: 0 auto;
    }


    /* ==========================================================================
   NAVBAR
========================================================================== */

    .navbar {

        position: sticky;

        top: 0;

        z-index: 1000;

        border-bottom:
            1px solid var(--border);

        background:
            rgba(255, 255, 255, .92);

        backdrop-filter:
            blur(18px);
    }

    body.dark .navbar {
        background:
            rgba(15, 23, 42, .92);
    }

    .nav-inner {

        min-height: 76px;

        display: flex;

        align-items: center;

        gap: 15px;
    }

    .logo {

        display: flex;

        align-items: center;

        gap: 10px;

        flex-shrink: 0;

        color: var(--primary);

        font-size: 21px;

        font-weight: 800;
    }

    .logo-icon {

        width: 42px;

        height: 42px;

        display: flex;

        align-items: center;

        justify-content: center;

        border-radius: 13px;

        color: white;

        background:
            linear-gradient(135deg,
                #2563eb,
                #4f46e5);

        box-shadow:
            0 9px 25px rgba(37, 99, 235, .25);
    }

    .nav-links {

        flex: 1;

        display: flex;

        justify-content: center;

        gap: 4px;
    }

    .nav-links a {

        padding:
            10px 12px;

        border-radius: 10px;

        color: var(--muted);

        font-size: 11px;

        font-weight: 800;

        transition: var(--transition);
    }

    .nav-links a:hover,
    .nav-links a.active {

        color: var(--primary);

        background: var(--primary-soft);
    }

    .profile {

        display: flex;

        align-items: center;

        gap: 8px;

        padding:
            5px 11px 5px 5px;

        border:
            1px solid var(--border);

        border-radius: 50px;

        background: var(--white);

        transition: var(--transition);
    }

    .profile:hover {
        box-shadow: var(--shadow-sm);
    }

    .avatar {

        width: 38px;
        height: 38px;

        display: flex;

        align-items: center;
        justify-content: center;

        border-radius: 50%;

        color: white;

        background:
            linear-gradient(135deg,
                #2563eb,
                #6366f1);

        font-size: 13px;
        font-weight: 800;
    }

    .profile-info {
        max-width: 125px;
    }

    .profile-name,
    .profile-email {

        display: block;

        overflow: hidden;

        text-overflow: ellipsis;

        white-space: nowrap;
    }

    .profile-name {

        font-size: 10px;
        font-weight: 800;
    }

    .profile-email {

        color: var(--muted);

        font-size: 8px;
    }

    .nav-tools {

        display: flex;

        align-items: center;

        gap: 7px;
    }

    .icon-btn {

        position: relative;

        width: 40px;
        height: 40px;

        display: flex;

        align-items: center;
        justify-content: center;

        border:
            1px solid var(--border);

        border-radius: 11px;

        color: var(--muted);

        background: var(--white);

        transition: var(--transition);
    }

    .icon-btn:hover {

        color: var(--primary);

        transform: translateY(-2px);
    }

    .notification-dot {

        position: absolute;

        top: 7px;
        right: 7px;

        width: 7px;
        height: 7px;

        border-radius: 50%;

        background: var(--red);

        border: 2px solid var(--white);
    }

    .mobile-menu-btn {
        display: none;
    }


    /* ==========================================================================
   NOTIFICATION PANEL
========================================================================== */

    .notification-panel {

        position: fixed;

        z-index: 2000;

        top: 85px;

        right: 25px;

        width: 330px;

        padding: 14px;

        border:
            1px solid var(--border);

        border-radius: 18px;

        background: var(--white);

        box-shadow: var(--shadow-lg);

        opacity: 0;

        visibility: hidden;

        transform:
            translateY(-10px);

        transition: var(--transition);
    }

    .notification-panel.show {

        opacity: 1;

        visibility: visible;

        transform:
            translateY(0);
    }

    .notification-header {

        display: flex;

        align-items: center;

        justify-content: space-between;

        margin-bottom: 10px;
    }

    .notification-header strong {
        font-size: 13px;
    }

    .notification-header button {

        border: 0;

        background: transparent;

        color: var(--muted);
    }

    .notification-item {

        display: flex;

        gap: 10px;

        padding: 11px;

        border-radius: 12px;

        transition: var(--transition);
    }

    .notification-item:hover {
        background: var(--light);
    }

    .notification-icon {

        width: 35px;
        height: 35px;

        flex: 0 0 35px;

        display: flex;

        align-items: center;
        justify-content: center;

        border-radius: 10px;

        color: var(--primary);

        background: var(--primary-soft);
    }

    .notification-item strong {

        display: block;

        font-size: 9px;
    }

    .notification-item span {

        display: block;

        margin-top: 2px;

        color: var(--muted);

        font-size: 8px;
    }


    /* ==========================================================================
   MOBILE MENU
========================================================================== */

    .mobile-menu {

        display: none;

        position: absolute;

        top: calc(100% + 8px);

        left: 12px;
        right: 12px;

        padding: 8px;

        border:
            1px solid var(--border);

        border-radius: 17px;

        background: var(--white);

        box-shadow: var(--shadow-lg);
    }

    .mobile-menu.show {
        display: block;
    }

    .mobile-menu a {

        display: flex;

        align-items: center;

        gap: 11px;

        padding: 12px;

        border-radius: 11px;

        color: var(--muted);

        font-size: 11px;

        font-weight: 700;
    }

    .mobile-menu a:hover,
    .mobile-menu a.active {

        color: var(--primary);

        background: var(--primary-soft);
    }

    .mobile-menu a.logout {
        color: var(--red);
    }


    /* ==========================================================================
   HERO
========================================================================== */

    .hero {

        position: relative;

        overflow: hidden;

        padding:
            70px 0 135px;

        background:

            linear-gradient(90deg,
                rgba(239, 246, 255, .97),
                rgba(239, 246, 255, .82)),

            url("https://images.unsplash.com/photo-1507525428034-b723cf961d3e?auto=format&fit=crop&w=2200&q=90"
            ) center/cover;
    }

    body.dark .hero {

        background:

            linear-gradient(90deg,
                rgba(15, 23, 42, .95),
                rgba(15, 23, 42, .82)),

            url("https://images.unsplash.com/photo-1507525428034-b723cf961d3e?auto=format&fit=crop&w=2200&q=90"
            ) center/cover;
    }

    .hero::after {

        content: "";

        position: absolute;

        width: 500px;
        height: 500px;

        right: -180px;
        top: -220px;

        border-radius: 50%;

        background:
            rgba(37, 99, 235, .08);

        animation:
            float 6s ease-in-out infinite;
    }

    @keyframes float {

        0%,
        100% {
            transform: translateY(0);
        }

        50% {
            transform: translateY(18px);
        }
    }

    .hero-content {

        position: relative;

        z-index: 2;

        display: flex;

        align-items: center;

        justify-content: space-between;

        gap: 50px;
    }

    .hero-text {
        max-width: 720px;
    }

    .hero-badge {

        display: inline-flex;

        align-items: center;

        gap: 7px;

        margin-bottom: 17px;

        padding: 8px 13px;

        border:
            1px solid #bfdbfe;

        border-radius: 50px;

        color: var(--primary);

        background:
            rgba(255, 255, 255, .8);

        font-size: 9px;

        font-weight: 800;
    }

    .hero-badge i {
        color: var(--orange);
    }

    .hero-title {

        font-size:
            clamp(40px,
                5.3vw,
                64px);

        line-height: 1.08;

        letter-spacing: -2.5px;

        font-weight: 800;
    }

    .hero-title span {

        background:
            linear-gradient(90deg,
                #f97316,
                #ef4444);

        -webkit-background-clip: text;

        -webkit-text-fill-color: transparent;
    }

    .hero-description {

        max-width: 620px;

        margin:
            21px 0 29px;

        color: var(--muted);

        font-size: 13px;
    }

    .hero-actions {

        display: flex;

        flex-wrap: wrap;

        gap: 10px;
    }

    .btn {

        min-height: 45px;

        display: inline-flex;

        align-items: center;

        justify-content: center;

        gap: 8px;

        padding:
            11px 19px;

        border: 0;

        border-radius: 12px;

        font-size: 10px;

        font-weight: 800;

        transition: var(--transition);
    }

    .btn-primary {

        color: white;

        background: var(--primary);

        box-shadow:
            0 10px 25px rgba(37, 99, 235, .23);
    }

    .btn-primary:hover {

        background: var(--primary-dark);

        transform:
            translateY(-2px);
    }

    .btn-light {

        color: var(--dark);

        background: var(--white);

        box-shadow: var(--shadow-sm);
    }

    .btn-light:hover {
        transform: translateY(-2px);
    }

    .offer-card {

        min-width: 215px;

        padding: 27px;

        border:
            1px solid rgba(255, 255, 255, .7);

        border-radius: 22px;

        background:
            rgba(255, 255, 255, .94);

        box-shadow: var(--shadow-lg);

        text-align: center;

        backdrop-filter: blur(12px);

        animation:
            offerFloat 4s ease-in-out infinite;
    }

    @keyframes offerFloat {

        0%,
        100% {
            transform: translateY(0);
        }

        50% {
            transform: translateY(-8px);
        }
    }

    .offer-icon {

        width: 45px;
        height: 45px;

        display: flex;

        align-items: center;
        justify-content: center;

        margin: 0 auto 10px;

        border-radius: 14px;

        color: var(--orange);

        background: var(--orange-soft);
    }

    .offer-small {

        color: var(--orange);

        font-size: 8px;

        font-weight: 800;
    }

    .offer-card strong {

        display: block;

        margin: 2px 0;

        color: var(--primary);

        font-size: 34px;

        font-weight: 800;
    }

    .offer-card span {

        color: var(--muted);

        font-size: 9px;
    }


    /* ==========================================================================
   SEARCH
========================================================================== */

    .search-wrapper {

        position: relative;

        z-index: 20;

        margin-top: -66px;
    }

    .search-card {

        padding: 22px;

        border:
            1px solid var(--border);

        border-radius: 22px;

        background: var(--white);

        box-shadow:
            0 18px 50px rgba(15, 23, 42, .12);
    }

    .search-header {

        display: flex;

        align-items: center;

        justify-content: space-between;

        margin-bottom: 17px;
    }

    .search-tabs {

        display: flex;

        gap: 7px;
    }

    .search-tab {

        display: inline-flex;

        align-items: center;

        gap: 7px;

        padding: 8px 12px;

        border-radius: 9px;

        color: var(--muted);

        font-size: 10px;

        font-weight: 800;
    }

    .search-tab.active {

        color: var(--primary);

        background: var(--primary-soft);
    }

    .search-tip {

        color: var(--muted-light);

        font-size: 8px;
    }

    .booking-form {

        display: grid;

        grid-template-columns:
            1.55fr 1fr 1fr .72fr .72fr auto;

        gap: 9px;
    }

    .form-group {

        min-width: 0;

        padding: 10px 12px;

        border:
            1px solid var(--border);

        border-radius: 12px;

        background:
            var(--light);

        transition: var(--transition);
    }

    .form-group:focus-within {

        border-color: #93c5fd;

        background: var(--white);

        box-shadow:
            0 0 0 3px rgba(37, 99, 235, .07);
    }

    .form-group label {

        display: block;

        margin-bottom: 4px;

        color: var(--muted);

        font-size: 8px;

        font-weight: 800;
    }

    .form-group label i {

        margin-right: 3px;

        color: var(--primary);
    }

    .form-group input,
    .form-group select {

        width: 100%;

        padding: 0;

        border: 0;

        outline: 0;

        color: var(--dark);

        background: transparent;

        font-size: 10px;

        font-weight: 700;
    }

    .search-btn {

        min-height: 58px;

        padding: 0 23px;

        border: 0;

        border-radius: 12px;

        color: white;

        background: var(--primary);

        font-size: 10px;

        font-weight: 800;

        transition: var(--transition);
    }

    .search-btn:hover {

        background: var(--primary-dark);

        transform: translateY(-1px);
    }


    /* ==========================================================================
   MAIN
========================================================================== */

    main.container {
        position: relative;
    }

    .section {
        margin: 52px 0;
    }

    .section-header {

        display: flex;

        align-items: flex-end;

        justify-content: space-between;

        gap: 15px;

        margin-bottom: 21px;
    }

    .section-title {

        font-size: 22px;

        line-height: 1.2;

        font-weight: 800;

        letter-spacing: -.7px;
    }

    .section-subtitle {

        margin-top: 5px;

        color: var(--muted);

        font-size: 9px;
    }

    .view-all {

        display: inline-flex;

        align-items: center;

        gap: 6px;

        color: var(--primary);

        font-size: 9px;

        font-weight: 800;
    }


    /* ==========================================================================
   STATS
========================================================================== */

    .stats {

        display: grid;

        grid-template-columns:
            repeat(4, 1fr);

        gap: 14px;

        margin:
            32px 0 45px;
    }

    .stat-card {

        position: relative;

        overflow: hidden;

        display: flex;

        align-items: center;

        gap: 13px;

        padding: 19px;

        border:
            1px solid var(--border-light);

        border-radius: 18px;

        background: var(--white);

        box-shadow: var(--shadow-sm);

        transition: var(--transition);

        opacity: 0;

        transform: translateY(20px);
    }

    .stat-card.reveal {
        opacity: 1;
        transform: translateY(0);
    }

    .stat-card:hover {

        transform:
            translateY(-4px);

        box-shadow: var(--shadow);
    }

    .stat-icon {

        width: 48px;
        height: 48px;

        flex: 0 0 48px;

        display: flex;

        align-items: center;
        justify-content: center;

        border-radius: 14px;

        color: var(--primary);

        background: var(--primary-soft);
    }

    .stat-card:nth-child(2) .stat-icon {

        color: var(--green);

        background: var(--green-soft);
    }

    .stat-card:nth-child(3) .stat-icon {

        color: var(--yellow);

        background: var(--yellow-soft);
    }

    .stat-card:nth-child(4) .stat-icon {

        color: var(--purple);

        background: var(--purple-soft);
    }

    .stat-number {

        font-size: 20px;

        font-weight: 800;
    }

    .stat-label {

        margin-top: 2px;

        color: var(--muted);

        font-size: 8px;

        font-weight: 600;
    }

    .stat-change {

        margin-top: 4px;

        color: var(--green);

        font-size: 7px;

        font-weight: 700;
    }


    /* ==========================================================================
   UPCOMING
========================================================================== */

    .upcoming {

        position: relative;

        overflow: hidden;

        display: flex;

        align-items: center;

        justify-content: space-between;

        gap: 20px;

        margin-bottom: 45px;

        padding: 22px;

        border-radius: 20px;

        color: white;

        background:
            linear-gradient(135deg,
                #2563eb,
                #4f46e5);

        box-shadow:
            0 20px 50px rgba(37, 99, 235, .22);
    }

    .upcoming::after {

        content: "";

        position: absolute;

        width: 200px;
        height: 200px;

        right: -60px;
        top: -80px;

        border-radius: 50%;

        background:
            rgba(255, 255, 255, .08);
    }

    .upcoming-content {
        position: relative;
        z-index: 2;
    }

    .upcoming-label {

        font-size: 8px;

        font-weight: 800;

        opacity: .8;
    }

    .upcoming h3 {

        margin-top: 4px;

        font-size: 18px;

        font-weight: 800;
    }

    .upcoming p {

        margin-top: 5px;

        opacity: .82;

        font-size: 9px;
    }

    .countdown {

        position: relative;

        z-index: 2;

        display: flex;

        gap: 8px;
    }

    .count-box {

        min-width: 60px;

        padding: 9px;

        border-radius: 12px;

        background:
            rgba(255, 255, 255, .13);

        text-align: center;
    }

    .count-box strong {

        display: block;

        font-size: 18px;
    }

    .count-box span {

        font-size: 7px;

        opacity: .75;
    }


    /* ==========================================================================
   HOTEL GRID
========================================================================== */

    .booked-dates {
        margin: 14px 0 4px;
        padding: 12px 14px;
        border-radius: 14px;
        background: var(--surface-2);
        border: 1px solid var(--line);
    }

    .booked-dates-title {
        display: flex;
        align-items: center;
        gap: 7px;
        margin-bottom: 8px;
        font-size: 12.5px;
        font-weight: 800;
        color: var(--ink);
    }

    .booked-dates-title i {
        color: var(--red);
    }

    .booked-dates ul {
        margin: 0;
        padding: 0;
        list-style: none;
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
    }

    .booked-dates li {
        padding: 5px 10px;
        border-radius: 30px;
        font-size: 12px;
        font-weight: 700;
        color: var(--red);
        background: var(--red-soft);
    }

    .booked-more {
        display: inline-block;
        margin-top: 8px;
        font-size: 12px;
        font-weight: 800;
        color: var(--primary);
    }

    .booked-empty {
        margin: 0;
        display: flex;
        align-items: center;
        gap: 7px;
        font-size: 12.5px;
        color: var(--muted);
    }

    .booked-empty i {
        color: var(--green);
    }

    .hotel-grid {

        display: grid;

        grid-template-columns:
            repeat(3, 1fr);

        gap: 20px;
    }

    .hotel-card {

        overflow: hidden;

        border:
            1px solid var(--border-light);

        border-radius: 20px;

        background: var(--white);

        box-shadow: var(--shadow-sm);

        transition: var(--transition);

        opacity: 0;

        transform: translateY(25px);
    }

    .hotel-card.reveal {

        opacity: 1;

        transform: translateY(0);
    }

    .hotel-card:hover {

        transform:
            translateY(-7px);

        box-shadow: var(--shadow-lg);
    }

    .hotel-image {

        position: relative;

        height: 215px;

        overflow: hidden;
    }

    .hotel-image::after {

        content: "";

        position: absolute;

        inset: 0;

        background:
            linear-gradient(to top,
                rgba(15, 23, 42, .25),
                transparent 45%);
    }

    .hotel-image img {

        width: 100%;
        height: 100%;

        object-fit: cover;

        transition:
            transform .5s ease;
    }

    .hotel-card:hover .hotel-image img {
        transform: scale(1.07);
    }

    .favorite {

        position: absolute;

        z-index: 5;

        top: 13px;
        right: 13px;

        width: 37px;
        height: 37px;

        display: flex;

        align-items: center;
        justify-content: center;

        border: 0;

        border-radius: 50%;

        color: #ef4444;

        background:
            rgba(255, 255, 255, .95);

        box-shadow:
            0 7px 18px rgba(15, 23, 42, .12);

        transition: var(--transition);
    }

    .favorite:hover {
        transform: scale(1.08);
    }

    .favorite.active {

        color: white;

        background: #ef4444;
    }

    .rating {

        position: absolute;

        z-index: 5;

        left: 12px;
        bottom: 12px;

        display: inline-flex;

        align-items: center;

        gap: 5px;

        padding: 6px 10px;

        border-radius: 50px;

        color: #0f172a;

        background:
            rgba(255, 255, 255, .96);

        font-size: 8px;

        font-weight: 800;
    }

    .rating i {
        color: #f59e0b;
    }

    .hotel-body {
        padding: 17px;
    }

    .hotel-body h3 {

        overflow: hidden;

        text-overflow: ellipsis;

        white-space: nowrap;

        font-size: 14px;

        font-weight: 800;
    }

    .hotel-location {

        display: flex;

        align-items: center;

        gap: 5px;

        margin-top: 5px;

        color: var(--muted);

        font-size: 8px;
    }

    .hotel-location i {
        color: var(--primary);
    }

    .hotel-description {

        display: -webkit-box;

        -webkit-line-clamp: 2;

        -webkit-box-orient: vertical;

        overflow: hidden;

        min-height: 31px;

        margin-top: 11px;

        color: var(--muted);

        font-size: 9px;
    }

    .hotel-meta {

        display: flex;

        gap: 10px;

        margin-top: 12px;
    }

    .hotel-meta span {

        display: inline-flex;

        align-items: center;

        gap: 4px;

        color: var(--muted);

        font-size: 8px;

        font-weight: 700;
    }

    .hotel-meta i {
        color: var(--primary);
    }

    .hotel-footer {

        display: flex;

        align-items: center;

        justify-content: space-between;

        gap: 10px;

        margin-top: 14px;

        padding-top: 13px;

        border-top:
            1px solid var(--border-light);
    }

    .hotel-price {

        color: var(--primary);

        font-size: 15px;

        font-weight: 800;
    }

    .hotel-price small {

        color: var(--muted);

        font-size: 7px;

        font-weight: 600;
    }

    .hotel-link {

        display: inline-flex;

        align-items: center;

        justify-content: center;

        gap: 5px;

        padding: 9px 12px;

        border-radius: 9px;

        color: var(--primary);

        background: var(--primary-soft);

        font-size: 8px;

        font-weight: 800;

        transition: var(--transition);
    }

    .hotel-link:hover {

        color: white;

        background: var(--primary);
    }


    /* ==========================================================================
   RESERVATIONS
========================================================================== */

    .reservation-list {

        display: grid;

        gap: 11px;
    }

    .reservation {

        display: grid;

        grid-template-columns:
            minmax(0, 1fr) auto auto;

        align-items: center;

        gap: 20px;

        padding: 15px;

        border:
            1px solid var(--border-light);

        border-radius: 17px;

        background: var(--white);

        box-shadow: var(--shadow-sm);

        transition: var(--transition);

        opacity: 0;

        transform: translateX(-15px);
    }

    .reservation.reveal {

        opacity: 1;

        transform: translateX(0);
    }

    .reservation:hover {

        transform:
            translateX(4px);

        box-shadow: var(--shadow);
    }

    .reservation-info {

        min-width: 0;

        display: flex;

        align-items: center;

        gap: 12px;
    }

    .reservation-icon {

        width: 45px;
        height: 45px;

        flex: 0 0 45px;

        display: flex;

        align-items: center;
        justify-content: center;

        border-radius: 13px;

        color: var(--primary);

        background: var(--primary-soft);
    }

    .reservation-content {
        min-width: 0;
    }

    .reservation-title h3 {

        max-width: 320px;

        overflow: hidden;

        text-overflow: ellipsis;

        white-space: nowrap;

        font-size: 12px;

        font-weight: 800;
    }

    .reservation-room {

        margin-top: 3px;

        color: var(--muted);

        font-size: 8px;
    }

    .reservation-dates {

        margin-top: 4px;

        color: var(--muted);

        font-size: 8px;
    }

    .reservation-dates i {
        color: var(--primary);
    }

    .reservation-statuses {

        display: flex;

        align-items: center;

        gap: 6px;

        flex-wrap: wrap;
    }

    .status,
    .payment-status {

        display: inline-flex;

        align-items: center;

        gap: 5px;

        padding: 6px 9px;

        border-radius: 50px;

        font-size: 7px;

        font-weight: 800;

        white-space: nowrap;
    }

    .status-confirmed {
        color: #15803d;
        background: #dcfce7;
    }

    .status-pending {
        color: #a16207;
        background: #fef3c7;
    }

    .status-cancelled {
        color: #b91c1c;
        background: #fee2e2;
    }

    .status-checked-in {
        color: #0369a1;
        background: #e0f2fe;
    }

    .status-checked-out {
        color: #1d4ed8;
        background: #dbeafe;
    }

    .status-default {
        color: var(--muted);
        background: var(--surface-2);
    }

    .payment-paid {
        color: #15803d;
        background: #dcfce7;
    }

    .payment-pending {
        color: #a16207;
        background: #fef3c7;
    }

    .payment-failed {
        color: #b91c1c;
        background: #fee2e2;
    }

    .payment-cancelled {
        color: #64748b;
        background: var(--surface-2);
    }

    .payment-unpaid {
        color: #b45309;
        background: #fff7ed;
    }

    .reservation-price {
        text-align: right;
    }

    .reservation-price strong {

        display: block;

        color: var(--primary);

        font-size: 13px;

        font-weight: 800;
    }

    .reservation-price small {

        display: block;

        margin-top: 2px;

        color: var(--muted);

        font-size: 7px;
    }

    .reservation-actions {

        display: flex;

        align-items: center;

        gap: 6px;

        margin-top: 8px;
    }

    .small-btn {

        display: inline-flex;

        align-items: center;

        justify-content: center;

        gap: 5px;

        padding: 7px 9px;

        border: 0;

        border-radius: 8px;

        font-size: 7px;

        font-weight: 800;

        transition: var(--transition);
    }

    .small-btn:hover {
        transform: translateY(-1px);
    }

    .details-btn {

        color: var(--primary);

        background: var(--primary-soft);
    }

    .pay-btn {

        color: white;

        background: var(--green);
    }

    .cancel-btn {

        color: var(--red);

        background: var(--red-soft);
    }


    /* ==========================================================================
   PAYMENT
========================================================================== */

    .payment-overview {

        display: grid;

        grid-template-columns:
            repeat(3, 1fr);

        gap: 13px;
    }

    .payment-card {

        display: flex;

        align-items: center;

        gap: 12px;

        padding: 17px;

        border:
            1px solid var(--border-light);

        border-radius: 17px;

        background: var(--white);

        box-shadow: var(--shadow-sm);
    }

    .payment-card-icon {

        width: 42px;
        height: 42px;

        display: flex;

        align-items: center;
        justify-content: center;

        border-radius: 12px;
    }

    .payment-card.paid .payment-card-icon {

        color: var(--green);

        background: var(--green-soft);
    }

    .payment-card.pending .payment-card-icon {

        color: var(--yellow);

        background: var(--yellow-soft);
    }

    .payment-card.unpaid .payment-card-icon {

        color: var(--orange);

        background: var(--orange-soft);
    }

    .payment-card strong {

        display: block;

        font-size: 17px;

        font-weight: 800;
    }

    .payment-card span {

        color: var(--muted);

        font-size: 7px;
    }

    .payment-card small {

        display: block;

        margin-top: 2px;

        color: var(--muted);

        font-size: 7px;
    }


    /* ==========================================================================
   CHART
========================================================================== */

    .analytics-grid {

        display: grid;

        grid-template-columns:
            1.6fr 1fr;

        gap: 15px;
    }

    .analytics-card {

        padding: 20px;

        border:
            1px solid var(--border-light);

        border-radius: 18px;

        background: var(--white);

        box-shadow: var(--shadow-sm);
    }

    .analytics-card h3 {

        font-size: 12px;

        font-weight: 800;
    }

    .analytics-card p {

        margin-top: 3px;

        color: var(--muted);

        font-size: 8px;
    }

    .chart-wrapper {

        height: 260px;

        margin-top: 15px;
    }

    .progress-list {

        display: grid;

        gap: 15px;

        margin-top: 20px;
    }

    .progress-row {

        display: grid;

        gap: 6px;
    }

    .progress-top {

        display: flex;

        justify-content: space-between;

        font-size: 8px;

        font-weight: 800;
    }

    .progress-bar {

        height: 7px;

        overflow: hidden;

        border-radius: 50px;

        background: var(--light);
    }

    .progress-fill {

        height: 100%;

        border-radius: 50px;

        background: var(--primary);

        transition: width 1s ease;
    }

    .progress-fill.green {
        background: var(--green);
    }

    .progress-fill.orange {
        background: var(--orange);
    }

    .progress-fill.red {
        background: var(--red);
    }


    /* ==========================================================================
   FEATURES
========================================================================== */

    .features {

        display: grid;

        grid-template-columns:
            repeat(5, 1fr);

        gap: 11px;
    }

    .feature {

        padding: 18px 14px;

        border:
            1px solid var(--border-light);

        border-radius: 16px;

        background: var(--white);

        box-shadow: var(--shadow-sm);

        text-align: center;

        transition: var(--transition);
    }

    .feature:hover {

        transform:
            translateY(-4px);

        box-shadow: var(--shadow);
    }

    .feature-icon {

        width: 42px;
        height: 42px;

        display: flex;

        align-items: center;
        justify-content: center;

        margin: 0 auto 9px;

        border-radius: 12px;

        color: var(--primary);

        background: var(--primary-soft);
    }

    .feature:nth-child(2) .feature-icon {

        color: var(--green);

        background: var(--green-soft);
    }

    .feature:nth-child(3) .feature-icon {

        color: var(--purple);

        background: var(--purple-soft);
    }

    .feature:nth-child(4) .feature-icon {

        color: var(--orange);

        background: var(--orange-soft);
    }

    .feature:nth-child(5) .feature-icon {

        color: var(--cyan);

        background: var(--cyan-soft);
    }

    .feature h4 {

        font-size: 9px;

        font-weight: 800;
    }

    .feature p {

        margin-top: 3px;

        color: var(--muted);

        font-size: 7px;
    }


    /* ==========================================================================
   EMPTY
========================================================================== */

    .empty-box {

        grid-column: 1 / -1;

        padding: 45px 20px;

        border:
            1px solid var(--border-light);

        border-radius: 20px;

        background: var(--white);

        box-shadow: var(--shadow-sm);

        text-align: center;
    }

    .empty-icon {

        width: 58px;
        height: 58px;

        display: flex;

        align-items: center;
        justify-content: center;

        margin: 0 auto 13px;

        border-radius: 18px;

        color: var(--primary);

        background: var(--primary-soft);

        font-size: 23px;
    }

    .empty-box h3 {

        margin-bottom: 5px;

        font-size: 14px;

        font-weight: 800;
    }

    .empty-box p {

        margin-bottom: 17px;

        color: var(--muted);

        font-size: 9px;
    }


    /* ==========================================================================
   MODAL
========================================================================== */

    .modal {

        position: fixed;

        inset: 0;

        z-index: 5000;

        display: flex;

        align-items: center;

        justify-content: center;

        padding: 20px;

        background:
            rgba(15, 23, 42, .65);

        backdrop-filter:
            blur(6px);

        opacity: 0;

        visibility: hidden;

        transition: var(--transition);
    }

    .modal.show {

        opacity: 1;

        visibility: visible;
    }

    .modal-card {

        width:
            min(560px,
                100%);

        max-height:
            90vh;

        overflow: auto;

        border-radius: 22px;

        background: var(--white);

        box-shadow: var(--shadow-lg);

        transform:
            translateY(20px) scale(.97);

        transition: var(--transition);
    }

    .modal.show .modal-card {

        transform:
            translateY(0) scale(1);
    }

    .modal-header {

        display: flex;

        align-items: center;

        justify-content: space-between;

        padding: 20px;

        border-bottom:
            1px solid var(--border-light);
    }

    .modal-header h3 {

        font-size: 15px;

        font-weight: 800;
    }

    .modal-close {

        width: 35px;
        height: 35px;

        border: 0;

        border-radius: 10px;

        color: var(--muted);

        background: var(--light);
    }

    .modal-body {
        padding: 20px;
    }

    .detail-grid {

        display: grid;

        grid-template-columns:
            repeat(2, 1fr);

        gap: 10px;
    }

    .detail-box {

        padding: 12px;

        border-radius: 12px;

        background: var(--light);
    }

    .detail-box span {

        display: block;

        color: var(--muted);

        font-size: 7px;

        font-weight: 700;
    }

    .detail-box strong {

        display: block;

        margin-top: 3px;

        font-size: 10px;
    }


    /* ==========================================================================
   FOOTER
========================================================================== */

    footer {

        margin-top: 75px;

        padding: 52px 0 24px;

        color: white;

        background: #0f172a;
    }

    .footer-grid {

        display: grid;

        grid-template-columns:
            2fr 1fr 1fr 1.2fr;

        gap: 35px;
    }

    .footer-brand {
        max-width: 380px;
    }

    .footer-logo {

        display: flex;

        align-items: center;

        gap: 9px;

        margin-bottom: 13px;

        font-size: 18px;

        font-weight: 800;
    }

    .footer-logo i {
        color: #60a5fa;
    }

    .footer p {

        color: #94a3b8;

        font-size: 8px;

        line-height: 1.8;
    }

    .footer h4 {

        margin-bottom: 13px;

        font-size: 10px;

        font-weight: 800;
    }

    .footer ul {
        list-style: none;
    }

    .footer li {

        margin-bottom: 8px;

        color: #94a3b8;

        font-size: 8px;
    }

    .footer li a:hover {
        color: white;
    }

    .footer li i {

        width: 18px;

        color: #60a5fa;
    }

    .footer-bottom {

        margin-top: 35px;

        padding-top: 19px;

        border-top:
            1px solid rgba(255, 255, 255, .08);

        color: #64748b;

        text-align: center;

        font-size: 7px;
    }


    /* ==========================================================================
   BACK TOP
========================================================================== */

    .back-top {

        position: fixed;

        z-index: 900;

        right: 20px;

        bottom: 20px;

        width: 42px;
        height: 42px;

        display: flex;

        align-items: center;
        justify-content: center;

        border: 0;

        border-radius: 50%;

        color: white;

        background: var(--primary);

        box-shadow:
            0 10px 25px rgba(37, 99, 235, .3);

        opacity: 0;

        visibility: hidden;

        transform: translateY(10px);

        transition: var(--transition);
    }

    .back-top.show {

        opacity: 1;

        visibility: visible;

        transform: translateY(0);
    }


    /* ==========================================================================
   TOAST
========================================================================== */

    .toast {

        position: fixed;

        z-index: 10000;

        right: 20px;

        bottom: 75px;

        display: flex;

        align-items: center;

        gap: 9px;

        max-width: 320px;

        padding: 12px 15px;

        border:
            1px solid var(--border);

        border-radius: 12px;

        color: var(--dark);

        background: var(--white);

        box-shadow: var(--shadow-lg);

        font-size: 9px;

        font-weight: 700;

        opacity: 0;

        visibility: hidden;

        transform: translateY(10px);

        transition: var(--transition);
    }

    .toast.show {

        opacity: 1;

        visibility: visible;

        transform: translateY(0);
    }

    .toast i {
        color: var(--green);
    }


    /* ==========================================================================
   LOADER
========================================================================== */

    .page-loader {

        position: fixed;

        inset: 0;

        z-index: 9999;

        display: flex;

        align-items: center;

        justify-content: center;

        background: var(--white);

        transition: .35s ease;
    }

    .page-loader.hide {

        opacity: 0;

        visibility: hidden;
    }

    .loader-wrapper {
        text-align: center;
    }

    .loader {

        width: 45px;
        height: 45px;

        margin: auto;

        border:
            4px solid #dbeafe;

        border-top-color:
            var(--primary);

        border-radius: 50%;

        animation:
            spin .8s linear infinite;
    }

    .loader-text {

        margin-top: 10px;

        color: var(--muted);

        font-size: 8px;

        font-weight: 700;
    }

    @keyframes spin {
        to {
            transform: rotate(360deg);
        }
    }


    /* ==========================================================================
   RESPONSIVE
========================================================================== */

    @media (max-width:1100px) {

        .nav-links {
            display: none;
        }

        .mobile-menu-btn {
            display: flex;
        }

        .nav-tools {
            margin-left: auto;
        }

        .booking-form {

            grid-template-columns:
                repeat(3, 1fr);
        }

        .search-btn {
            width: 100%;
        }

        .hotel-grid {
            grid-template-columns:
                repeat(2, 1fr);
        }

        .stats {
            grid-template-columns:
                repeat(2, 1fr);
        }

        .features {
            grid-template-columns:
                repeat(3, 1fr);
        }

        .analytics-grid {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width:768px) {

        .container {
            width: calc(100% - 24px);
        }

        .nav-inner {
            min-height: 68px;
        }

        .profile-info {
            display: none;
        }

        .profile {
            margin-left: 0;
        }

        .hero {
            padding: 58px 0 105px;
        }

        .hero-content {

            flex-direction: column;

            text-align: center;
        }

        .hero-text {
            max-width: 100%;
        }

        .hero-title {

            font-size: 39px;

            letter-spacing: -1.6px;
        }

        .hero-description {

            margin-left: auto;

            margin-right: auto;

            font-size: 10px;
        }

        .hero-actions {
            justify-content: center;
        }

        .offer-card {

            width: 100%;

            max-width: 330px;
        }

        .search-wrapper {
            margin-top: -55px;
        }

        .search-header {

            align-items: flex-start;

            flex-direction: column;
        }

        .search-tip {
            display: none;
        }

        .booking-form {
            grid-template-columns: 1fr;
        }

        .search-btn {
            min-height: 48px;
        }

        .stats {
            grid-template-columns:
                1fr 1fr;
        }

        .hotel-grid {
            grid-template-columns: 1fr;
        }

        .hotel-image {
            height: 225px;
        }

        .reservation {
            grid-template-columns: 1fr;
            gap: 13px;
        }

        .reservation-price {
            text-align: left;
        }

        .reservation-statuses {
            justify-content: flex-start;
        }

        .payment-overview {
            grid-template-columns: 1fr;
        }

        .features {
            grid-template-columns:
                1fr 1fr;
        }

        .footer-grid {
            grid-template-columns:
                1fr 1fr;
        }

        .upcoming {

            align-items: flex-start;

            flex-direction: column;
        }

        .countdown {
            width: 100%;
        }

        .count-box {
            flex: 1;
        }

        .notification-panel {

            left: 12px;

            right: 12px;

            width: auto;
        }
    }

    @media (max-width:480px) {

        .logo {
            font-size: 18px;
        }

        .logo-icon {
            width: 38px;
            height: 38px;
        }

        .hero-title {
            font-size: 32px;
        }

        .hero-actions {
            flex-direction: column;
        }

        .hero-actions .btn {
            width: 100%;
        }

        .stats {
            grid-template-columns: 1fr;
        }

        .section {
            margin: 40px 0;
        }

        .section-title {
            font-size: 19px;
        }

        .hotel-image {
            height: 205px;
        }

        .features {
            grid-template-columns: 1fr;
        }

        .feature {

            display: flex;

            align-items: center;

            gap: 12px;

            text-align: left;
        }

        .feature-icon {

            flex: 0 0 42px;

            margin: 0;
        }

        .footer-grid {
            grid-template-columns: 1fr;
        }

        .detail-grid {
            grid-template-columns: 1fr;
        }

        .countdown {
            gap: 5px;
        }

        .count-box {
            min-width: 0;
        }
    }

    @media (prefers-reduced-motion:reduce) {

        *,
        *::before,
        *::after {

            scroll-behavior: auto !important;

            animation-duration: .01ms !important;

            animation-iteration-count: 1 !important;

            transition-duration: .01ms !important;
        }
    }

    /* Refined dashboard visuals */
    .hero::before {
        content: "";
        position: absolute;
        inset: 0;
        pointer-events: none;
        background:
            radial-gradient(circle at 85% 15%, rgba(255, 255, 255, .20), transparent 24rem),
            linear-gradient(90deg, rgba(15, 23, 42, .15), transparent 55%);
    }

    .hero-content {
        position: relative;
        z-index: 1;
    }

    .search-card {
        border: 1px solid rgba(255, 255, 255, .78);
        background: rgba(255, 255, 255, .94);
        backdrop-filter: blur(20px);
    }

    .stat-card,
    .hotel-card,
    .analytics-card,
    .payment-card,
    .feature {
        border: 1px solid rgba(226, 232, 240, .88);
    }

    .stat-card:hover,
    .hotel-card:hover,
    .payment-card:hover,
    .feature:hover {
        transform: translateY(-5px);
        box-shadow: 0 24px 58px rgba(15, 23, 42, .13);
    }

    .hotel-location-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }

    .map-link {
        flex: 0 0 auto;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 6px 8px;
        border: 1px solid #bfdbfe;
        border-radius: 8px;
        color: var(--primary);
        background: var(--surface-3);
        font-size: 8px;
        font-weight: 800;
        transition: .2s ease;
    }

    .map-link:hover {
        color: #fff;
        background: var(--primary);
        transform: translateY(-1px);
    }

    @media (max-width: 600px) {
        .hero-actions {
            display: grid;
            grid-template-columns: 1fr;
        }

        .hero-actions .btn {
            width: 100%;
        }

        .search-card {
            border-radius: 20px;
        }
    }
    </style>

    <link rel="stylesheet" href="../assets/css/user-modern.css">


    <script src="../assets/js/user-modern.js" defer></script>
</head>

<body>

    <!-- ==========================================================================
 LOADER
========================================================================== -->

    <div class="page-loader" id="pageLoader">

        <div class="loader-wrapper">

            <div class="loader"></div>

            <div class="loader-text">
                Loading We Booking...
            </div>

        </div>

    </div>


    <?php
    require_once dirname(__DIR__)
        . "/includes/user-header.php";
    ?>


    <!-- ==========================================================================
 HERO
========================================================================== -->

    <section class="hero">

        <div class="container hero-content">

            <div class="hero-text">

                <div class="hero-badge">

                    <i class="fa-solid fa-sparkles"></i>

                    SMART HOTEL BOOKING

                </div>


                <h1 class="hero-title">

                    Explore the World.
                    <br>

                    Create
                    <span>
                        Memories.
                    </span>

                </h1>


                <p class="hero-description">

                    Discover beautiful hotels,
                    comfortable rooms and exclusive
                    deals. Everything you need for
                    your next unforgettable stay is
                    right here.

                </p>


                <div class="hero-actions">

                    <a href="hotels.php" class="btn btn-primary">

                        Explore Hotels

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>


                    <a href="reservations.php" class="btn btn-light">

                        <i class="fa-solid fa-calendar-check"></i>

                        My Reservations

                    </a>

                </div>

            </div>


            <div class="offer-card">

                <div class="offer-icon">

                    <i class="fa-solid fa-fire"></i>

                </div>

                <div class="offer-small">
                    LIMITED OFFER
                </div>

                <strong>
                    30% OFF
                </strong>

                <span>
                    Selected hotel bookings
                </span>

            </div>

        </div>

    </section>


    <!-- ==========================================================================
 SEARCH
========================================================================== -->

    <div class="container search-wrapper">

        <div class="search-card">

            <div class="search-header">

                <div class="search-tabs">

                    <span class="search-tab active">

                        <i class="fa-solid fa-hotel"></i>

                        Hotels

                    </span>

                    <span class="search-tab">

                        <i class="fa-solid fa-bed"></i>

                        Rooms

                    </span>

                </div>

                <span class="search-tip">
                    Find your perfect stay
                </span>

            </div>


            <form method="GET" action="dashboard.php" class="booking-form" id="bookingSearchForm">

                <div class="form-group">

                    <label>

                        <i class="fa-solid fa-location-dot"></i>

                        Destination

                    </label>

                    <input type="text" name="search" value="<?= e($search) ?>" placeholder="City or hotel name"
                        autocomplete="off">

                </div>


                <div class="form-group">

                    <label>

                        <i class="fa-regular fa-calendar"></i>

                        Check-in

                    </label>

                    <input type="date" name="check_in" value="<?= e($checkIn) ?>">

                </div>


                <div class="form-group">

                    <label>

                        <i class="fa-regular fa-calendar-check"></i>

                        Check-out

                    </label>

                    <input type="date" name="check_out" value="<?= e($checkOut) ?>">

                </div>


                <div class="form-group">

                    <label>

                        <i class="fa-solid fa-user"></i>

                        Adults

                    </label>

                    <select name="adults">

                        <?php
                    for (
                        $i = 1;
                        $i <= 10;
                        $i++
                    ):
                    ?>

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

                        <i class="fa-solid fa-child"></i>

                        Children

                    </label>

                    <select name="children">

                        <?php
                    for (
                        $i = 0;
                        $i <= 6;
                        $i++
                    ):
                    ?>

                        <option value="<?= $i ?>" <?= $children === $i
                                ? "selected"
                                : "" ?>>
                            <?= $i ?>
                        </option>

                        <?php endfor; ?>

                    </select>

                </div>


                <button type="submit" class="search-btn" id="searchButton">

                    <i class="fa-solid fa-magnifying-glass"></i>

                    Search

                </button>

            </form>

        </div>

    </div>


    <!-- ==========================================================================
 MAIN
========================================================================== -->

    <main class="container">


        <!-- ==========================================================================
 STATS
========================================================================== -->

        <section class="stats">

            <div class="stat-card">

                <div class="stat-icon">

                    <i class="fa-solid fa-calendar-check"></i>

                </div>

                <div>

                    <div class="stat-number">
                        <?= $totalBookings ?>
                    </div>

                    <div class="stat-label">
                        Total Bookings
                    </div>

                    <div class="stat-change">
                        <i class="fa-solid fa-chart-line"></i>
                        All reservations
                    </div>

                </div>

            </div>


            <div class="stat-card">

                <div class="stat-icon">

                    <i class="fa-solid fa-circle-check"></i>

                </div>

                <div>

                    <div class="stat-number">
                        <?= $confirmedBookings ?>
                    </div>

                    <div class="stat-label">
                        Confirmed
                    </div>

                    <div class="stat-change">
                        <i class="fa-solid fa-check"></i>
                        Ready to stay
                    </div>

                </div>

            </div>


            <div class="stat-card">

                <div class="stat-icon">

                    <i class="fa-solid fa-clock"></i>

                </div>

                <div>

                    <div class="stat-number">
                        <?= $pendingBookings ?>
                    </div>

                    <div class="stat-label">
                        Pending
                    </div>

                    <div class="stat-change">
                        <i class="fa-solid fa-hourglass-half"></i>
                        Awaiting confirmation
                    </div>

                </div>

            </div>


            <div class="stat-card">

                <div class="stat-icon">

                    <i class="fa-solid fa-wallet"></i>

                </div>

                <div>

                    <div class="stat-number">
                        <?= money($totalSpent) ?>
                    </div>

                    <div class="stat-label">
                        Total Spent
                    </div>

                    <div class="stat-change">
                        <i class="fa-solid fa-receipt"></i>
                        Booking expenses
                    </div>

                </div>

            </div>

        </section>


        <!-- ==========================================================================
 UPCOMING
========================================================================== -->

        <?php if (
    $upcomingReservation
): ?>

        <?php

$upHotel =
    (string) (
        $upcomingReservation["hotel_name"]
        ?? "Hotel"
    );

$upRoom =
    (string) (
        $upcomingReservation["room_number"]
        ?? "-"
    );

$upDate =
    (string) (
        $upcomingReservation["check_in"]
        ?? ""
    );

?>

        <section class="upcoming">

            <div class="upcoming-content">

                <div class="upcoming-label">
                    YOUR NEXT STAY
                </div>

                <h3>
                    <?= e($upHotel) ?>
                </h3>

                <p>
                    Room <?= e($upRoom) ?>
                    •
                    Check-in
                    <?= e($upDate) ?>
                </p>

            </div>


            <div class="countdown" id="countdown" data-date="<?= e($upDate) ?>">

                <div class="count-box">

                    <strong id="days">
                        00
                    </strong>

                    <span>
                        DAYS
                    </span>

                </div>

                <div class="count-box">

                    <strong id="hours">
                        00
                    </strong>

                    <span>
                        HOURS
                    </span>

                </div>

                <div class="count-box">

                    <strong id="minutes">
                        00
                    </strong>

                    <span>
                        MINUTES
                    </span>

                </div>

                <div class="count-box">

                    <strong id="seconds">
                        00
                    </strong>

                    <span>
                        SECONDS
                    </span>

                </div>

            </div>

        </section>

        <?php endif; ?>


        <!-- ==========================================================================
 HOTELS
========================================================================== -->

        <section class="section" id="rooms">

            <div class="section-header">

                <div>

                    <h2 class="section-title">
                        Available Rooms
                    </h2>

                    <p class="section-subtitle">
                        Check which dates are already booked before you reserve
                    </p>

                </div>

                <a href="rooms.php" class="view-all">
                    View All
                    <i class="fa-solid fa-arrow-right"></i>
                </a>

            </div>

            <div class="hotel-grid">

                <?php if (empty($homeRooms)): ?>

                <div class="empty-box">
                    <div class="empty-icon">
                        <i class="fa-solid fa-bed"></i>
                    </div>
                    <h3>No rooms available</h3>
                    <p>There are currently no rooms open for booking.</p>
                    <a href="hotels.php" class="btn btn-primary">Browse Hotels</a>
                </div>

                <?php endif; ?>

                <?php foreach ($homeRooms as $room): ?>

                <?php
                $roomId = (int) $room["id"];
                $roomImage = roomImageUrl($room["image"] ?? null, $room["hotel_image"] ?? null);
                $roomTitle = trim((string) $room["room_type"]) . " · Room " . trim((string) $room["room_number"]);
                $roomPlace = trim((string) ($room["hotel_name"] ?? "Hotel"));
                $roomCity = trim((string) ($room["hotel_city"] ?: $room["hotel_address"] ?: ""));
                $roomPrice = (float) $room["price"];
                $roomRating = max(0, min(5, (float) ($room["hotel_rating"] ?? 0)));
                $booked = $roomBookedDates[$roomId] ?? [];
                $bookedShown = array_slice($booked, 0, 3);
                $bookedMore = count($booked) - count($bookedShown);
                ?>

                <article class="hotel-card room-card" data-room-id="<?= $roomId ?>">

                    <div class="hotel-image">

                        <img src="<?= e($roomImage) ?>" alt="<?= e($roomTitle) ?>" loading="lazy">

                        <div class="rating">
                            <i class="fa-solid fa-star"></i>
                            <?= number_format($roomRating, 1) ?>
                        </div>

                    </div>

                    <div class="hotel-body">

                        <h3><?= e($roomTitle) ?></h3>

                        <div class="hotel-location-row">
                            <div class="hotel-location">
                                <i class="fa-solid fa-hotel"></i>
                                <?= e($roomPlace) ?><?= $roomCity !== "" ? " · " . e($roomCity) : "" ?>
                            </div>
                        </div>

                        <div class="hotel-meta">
                            <span>
                                <i class="fa-solid fa-user-group"></i>
                                <?= (int) $room["capacity"] ?> guests
                            </span>
                        </div>

                        <div class="booked-dates" aria-label="Booked dates for this room">

                            <div class="booked-dates-title">
                                <i class="fa-regular fa-calendar-xmark"></i>
                                Booked dates
                            </div>

                            <?php if ($bookedShown): ?>

                            <ul>
                                <?php foreach ($bookedShown as $b): ?>
                                <li>
                                    <?= e(bookedDateLabel((string) $b["check_in"], (string) $b["check_out"])) ?>
                                </li>
                                <?php endforeach; ?>
                            </ul>

                            <?php if ($bookedMore > 0): ?>
                            <a class="booked-more" href="room-details.php?id=<?= $roomId ?>">
                                +<?= $bookedMore ?> more
                            </a>
                            <?php endif; ?>

                            <?php else: ?>

                            <p class="booked-empty">
                                <i class="fa-solid fa-circle-check"></i>
                                No bookings yet. Every date is open.
                            </p>

                            <?php endif; ?>

                        </div>

                        <div class="hotel-footer">

                            <div class="hotel-price">
                                <?= $roomPrice > 0 ? money($roomPrice) : "Contact" ?>
                                <?php if ($roomPrice > 0): ?><small>/ night</small><?php endif; ?>
                            </div>

                            <a href="room-details.php?<?= e(http_build_query([
                                "id" => $roomId,
                                "check_in" => $checkIn,
                                "check_out" => $checkOut,
                                "adults" => $adults,
                                "children" => $children,
                            ])) ?>" class="hotel-link">
                                View Room
                                <i class="fa-solid fa-arrow-right"></i>
                            </a>

                        </div>

                    </div>

                </article>

                <?php endforeach; ?>

            </div>

        </section>



        <!-- ==========================================================================
 FEATURES
========================================================================== -->

        <section class="section">

            <div class="features">

                <div class="feature">

                    <div class="feature-icon">
                        <i class="fa-solid fa-tags"></i>
                    </div>

                    <h4>
                        Best Price
                    </h4>

                    <p>
                        Best available rates
                    </p>

                </div>


                <div class="feature">

                    <div class="feature-icon">
                        <i class="fa-solid fa-headset"></i>
                    </div>

                    <h4>
                        24/7 Support
                    </h4>

                    <p>
                        Always available
                    </p>

                </div>


                <div class="feature">

                    <div class="feature-icon">
                        <i class="fa-solid fa-shield-halved"></i>
                    </div>

                    <h4>
                        Secure Booking
                    </h4>

                    <p>
                        Safe & protected
                    </p>

                </div>


                <div class="feature">

                    <div class="feature-icon">
                        <i class="fa-solid fa-calendar-xmark"></i>
                    </div>

                    <h4>
                        Easy Cancellation
                    </h4>

                    <p>
                        Flexible policies
                    </p>

                </div>


                <div class="feature">

                    <div class="feature-icon">
                        <i class="fa-solid fa-hotel"></i>
                    </div>

                    <h4>
                        Top Hotels
                    </h4>

                    <p>
                        Quality stays
                    </p>

                </div>

            </div>

        </section>


    </main>


    <!-- ==========================================================================
 FOOTER
========================================================================== -->

    <footer>

        <div class="container">

            <div class="footer-grid">


                <div class="footer-brand">

                    <div class="footer-logo">

                        <i class="fa-solid fa-hotel"></i>

                        We Booking

                    </div>

                    <p>

                        Explore More.
                        Worry Less.

                        Discover hotels,
                        rooms and unforgettable
                        travel experiences with
                        simple and secure booking.

                    </p>

                </div>


                <div class="footer">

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


                <div class="footer">

                    <h4>
                        My Account
                    </h4>

                    <ul>

                        <li>
                            <a href="reservations.php">
                                Reservations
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


                <div class="footer">

                    <h4>
                        Contact
                    </h4>

                    <ul>

                        <li>
                            <i class="fa-solid fa-phone"></i>
                            +855 86 232 414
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


    <!-- ==========================================================================
 BACK TOP
========================================================================== -->

    <button type="button" class="back-top" id="backTop" aria-label="Back to top">

        <i class="fa-solid fa-arrow-up"></i>

    </button>


    <!-- ==========================================================================
 TOAST
========================================================================== -->

    <div class="toast" id="toast">

        <i class="fa-solid fa-circle-check"></i>

        <span id="toastMessage">
            Done
        </span>

    </div>


    <!-- ==========================================================================
 MODAL
========================================================================== -->

    <div class="modal" id="reservationModal">

        <div class="modal-card">

            <div class="modal-header">

                <h3>
                    Reservation Details
                </h3>

                <button type="button" class="modal-close" id="modalClose">

                    <i class="fa-solid fa-xmark"></i>

                </button>

            </div>


            <div class="modal-body" id="modalBody">

            </div>

        </div>

    </div>


    <script>
    /* ==========================================================================
   PHP DATA
========================================================================== */

    const csrfToken =
        <?= json_encode($csrfToken) ?>;

    const reservations =
        <?= json_encode(
        $myReservations,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    ) ?>;


    /* ==========================================================================
       PAGE LOADER
    ========================================================================== */

    window.addEventListener(
        "load",
        function() {

            const loader =
                document.getElementById(
                    "pageLoader"
                );

            if (loader) {

                setTimeout(
                    function() {

                        loader.classList.add(
                            "hide"
                        );

                    },
                    250
                );
            }
        }
    );


    /* ==========================================================================
       MOBILE MENU
    ========================================================================== */

    const mobileMenuBtn =
        document.getElementById(
            "mobileMenuBtn"
        );

    const mobileMenu =
        document.getElementById(
            "mobileMenu"
        );

    if (
        mobileMenuBtn &&
        mobileMenu
    ) {

        mobileMenuBtn.addEventListener(
            "click",
            function(event) {

                event.stopPropagation();

                mobileMenu.classList.toggle(
                    "show"
                );

                document.body.classList.toggle(
                    "menu-open"
                );

                const icon =
                    mobileMenuBtn.querySelector(
                        "i"
                    );

                if (
                    mobileMenu.classList.contains(
                        "show"
                    )
                ) {

                    icon.classList.remove(
                        "fa-bars"
                    );

                    icon.classList.add(
                        "fa-xmark"
                    );

                } else {

                    icon.classList.remove(
                        "fa-xmark"
                    );

                    icon.classList.add(
                        "fa-bars"
                    );
                }
            }
        );
    }


    /* ==========================================================================
       CLOSE MOBILE
    ========================================================================== */

    document.addEventListener(
        "click",
        function(event) {

            if (
                !mobileMenu ||
                !mobileMenuBtn
            ) {
                return;
            }

            if (
                !mobileMenu.contains(
                    event.target
                ) &&
                !mobileMenuBtn.contains(
                    event.target
                )
            ) {

                mobileMenu.classList.remove(
                    "show"
                );

                document.body.classList.remove(
                    "menu-open"
                );

                const icon =
                    mobileMenuBtn.querySelector(
                        "i"
                    );

                if (icon) {

                    icon.classList.remove(
                        "fa-xmark"
                    );

                    icon.classList.add(
                        "fa-bars"
                    );
                }
            }
        }
    );


    /* ==========================================================================
       FAVORITES
    ========================================================================== */

    function getFavorites() {

        try {

            const saved =
                localStorage.getItem(
                    "travelora_favorites"
                );

            const favorites =
                saved ?
                JSON.parse(saved) : [];

            return Array.isArray(
                    favorites
                ) ?
                favorites : [];

        } catch (error) {

            return [];
        }
    }

    function saveFavorites(
        favorites
    ) {

        try {

            localStorage.setItem(
                "travelora_favorites",
                JSON.stringify(
                    favorites
                )
            );

        } catch (error) {

            console.error(
                "Favorite save error",
                error
            );
        }
    }

    function updateFavoriteButton(
        button,
        active
    ) {

        if (!button) {
            return;
        }

        const icon =
            button.querySelector(
                "i"
            );

        if (!icon) {
            return;
        }

        if (active) {

            icon.classList.remove(
                "fa-regular"
            );

            icon.classList.add(
                "fa-solid"
            );

            button.classList.add(
                "active"
            );

            button.setAttribute(
                "aria-label",
                "Remove from favorites"
            );

        } else {

            icon.classList.remove(
                "fa-solid"
            );

            icon.classList.add(
                "fa-regular"
            );

            button.classList.remove(
                "active"
            );

            button.setAttribute(
                "aria-label",
                "Add to favorites"
            );
        }
    }

    function restoreFavorites() {

        const favorites =
            getFavorites();

        document
            .querySelectorAll(
                ".favorite"
            )
            .forEach(
                function(button) {

                    const id =
                        String(
                            button.dataset.hotelId ||
                            ""
                        );

                    updateFavoriteButton(
                        button,
                        favorites.includes(
                            id
                        )
                    );
                }
            );
    }

    document
        .querySelectorAll(
            ".favorite"
        )
        .forEach(
            function(button) {

                button.addEventListener(
                    "click",
                    function(event) {

                        event.preventDefault();

                        event.stopPropagation();

                        const id =
                            String(
                                button.dataset.hotelId ||
                                ""
                            );

                        if (!id) {
                            return;
                        }

                        let favorites =
                            getFavorites();

                        if (
                            favorites.includes(
                                id
                            )
                        ) {

                            favorites =
                                favorites.filter(
                                    function(
                                        item
                                    ) {
                                        return item !== id;
                                    }
                                );

                            updateFavoriteButton(
                                button,
                                false
                            );

                            showToast(
                                "Removed from favorites"
                            );

                        } else {

                            favorites.push(
                                id
                            );

                            updateFavoriteButton(
                                button,
                                true
                            );

                            showToast(
                                "Added to favorites"
                            );
                        }

                        saveFavorites(
                            favorites
                        );
                    }
                );
            }
        );

    restoreFavorites();


    /* ==========================================================================
       TOAST
    ========================================================================== */

    let toastTimer = null;

    function showToast(
        message
    ) {

        const toast =
            document.getElementById(
                "toast"
            );

        const text =
            document.getElementById(
                "toastMessage"
            );

        if (
            !toast ||
            !text
        ) {
            return;
        }

        text.textContent =
            message;

        toast.classList.add(
            "show"
        );

        clearTimeout(
            toastTimer
        );

        toastTimer =
            setTimeout(
                function() {

                    toast.classList.remove(
                        "show"
                    );

                },
                2300
            );
    }


    /* ==========================================================================
       DATE SEARCH VALIDATION
    ========================================================================== */

    const bookingForm =
        document.getElementById(
            "bookingSearchForm"
        );

    if (bookingForm) {

        const checkIn =
            bookingForm.querySelector(
                '[name="check_in"]'
            );

        const checkOut =
            bookingForm.querySelector(
                '[name="check_out"]'
            );

        const searchButton =
            document.getElementById(
                "searchButton"
            );

        const now =
            new Date();

        const year =
            now.getFullYear();

        const month =
            String(
                now.getMonth() + 1
            ).padStart(
                2,
                "0"
            );

        const day =
            String(
                now.getDate()
            ).padStart(
                2,
                "0"
            );

        const today =
            `${year}-${month}-${day}`;

        if (checkIn) {
            checkIn.min = today;
        }

        if (checkOut) {
            checkOut.min = today;
        }

        if (checkIn) {

            checkIn.addEventListener(
                "change",
                function() {

                    if (!checkOut) {
                        return;
                    }

                    if (
                        checkIn.value
                    ) {

                        checkOut.min =
                            checkIn.value;
                    }

                    if (
                        checkOut.value &&
                        checkOut.value <=
                        checkIn.value
                    ) {

                        checkOut.value =
                            "";
                    }
                }
            );
        }

        bookingForm.addEventListener(
            "submit",
            function(event) {

                const inDate =
                    checkIn?.value || "";

                const outDate =
                    checkOut?.value || "";

                if (
                    inDate &&
                    outDate &&
                    outDate <= inDate
                ) {

                    event.preventDefault();

                    showToast(
                        "Check-out must be after check-in."
                    );

                    checkOut?.focus();

                    return;
                }

                if (searchButton) {

                    searchButton.disabled =
                        true;

                    searchButton.innerHTML =
                        '<i class="fa-solid fa-spinner fa-spin"></i> Searching...';
                }
            }
        );
    }


    /* ==========================================================================
       COUNTDOWN
    ========================================================================== */

    function updateCountdown() {

        const countdown =
            document.getElementById(
                "countdown"
            );

        if (!countdown) {
            return;
        }

        const target =
            countdown.dataset.date;

        if (!target) {
            return;
        }

        const targetDate =
            new Date(
                target.replace(
                    " ",
                    "T"
                )
            ).getTime();

        const now =
            Date.now();

        let distance =
            targetDate - now;

        if (distance < 0) {
            distance = 0;
        }

        const days =
            Math.floor(
                distance /
                (1000 * 60 * 60 * 24)
            );

        const hours =
            Math.floor(
                (
                    distance %
                    (1000 * 60 * 60 * 24)
                ) /
                (1000 * 60 * 60)
            );

        const minutes =
            Math.floor(
                (
                    distance %
                    (1000 * 60 * 60)
                ) /
                (1000 * 60)
            );

        const seconds =
            Math.floor(
                (
                    distance %
                    (1000 * 60)
                ) /
                1000
            );

        document.getElementById(
                "days"
            ).textContent =
            String(days).padStart(
                2,
                "0"
            );

        document.getElementById(
                "hours"
            ).textContent =
            String(hours).padStart(
                2,
                "0"
            );

        document.getElementById(
                "minutes"
            ).textContent =
            String(minutes).padStart(
                2,
                "0"
            );

        document.getElementById(
                "seconds"
            ).textContent =
            String(seconds).padStart(
                2,
                "0"
            );
    }

    updateCountdown();

    setInterval(
        updateCountdown,
        1000
    );


    /* ==========================================================================
       MODAL
    ========================================================================== */

    const reservationModal =
        document.getElementById(
            "reservationModal"
        );

    const modalBody =
        document.getElementById(
            "modalBody"
        );

    const modalClose =
        document.getElementById(
            "modalClose"
        );

    function openModal() {

        if (!reservationModal) {
            return;
        }

        reservationModal.classList.add(
            "show"
        );

        document.body.style.overflow =
            "hidden";
    }

    function closeModal() {

        if (!reservationModal) {
            return;
        }

        reservationModal.classList.remove(
            "show"
        );

        document.body.style.overflow =
            "";
    }

    if (modalClose) {

        modalClose.addEventListener(
            "click",
            closeModal
        );
    }

    if (reservationModal) {

        reservationModal.addEventListener(
            "click",
            function(event) {

                if (
                    event.target ===
                    reservationModal
                ) {

                    closeModal();
                }
            }
        );
    }

    function showReservationDetails(
        reservationId
    ) {

        const reservation =
            reservations.find(
                function(item) {

                    return Number(
                        item.id
                    ) === Number(
                        reservationId
                    );
                }
            );

        if (
            !reservation ||
            !modalBody
        ) {
            return;
        }

        const hotel =
            reservation.hotel_name ||
            "Hotel";

        const city =
            reservation.hotel_city ||
            "-";

        const room =
            reservation.room_number ||
            "-";

        const roomType =
            reservation.room_type ||
            "-";

        const checkIn =
            reservation.check_in ||
            "-";

        const checkOut =
            reservation.check_out ||
            "-";

        const adults =
            reservation.adults ||
            1;

        const children =
            reservation.children ||
            0;

        const amount =
            Number(
                reservation.total_amount ||
                0
            );

        const status =
            reservation.status ||
            "pending";

        const payment =
            reservation.payment_status ||
            "unpaid";

        modalBody.innerHTML = `

        <div class="detail-grid">

            <div class="detail-box">

                <span>
                    Hotel
                </span>

                <strong>
                    ${escapeHtml(hotel)}
                </strong>

            </div>

            <div class="detail-box">

                <span>
                    City
                </span>

                <strong>
                    ${escapeHtml(city)}
                </strong>

            </div>

            <div class="detail-box">

                <span>
                    Room
                </span>

                <strong>
                    ${escapeHtml(room)}
                </strong>

            </div>

            <div class="detail-box">

                <span>
                    Room Type
                </span>

                <strong>
                    ${escapeHtml(roomType)}
                </strong>

            </div>

            <div class="detail-box">

                <span>
                    Check-in
                </span>

                <strong>
                    ${escapeHtml(checkIn)}
                </strong>

            </div>

            <div class="detail-box">

                <span>
                    Check-out
                </span>

                <strong>
                    ${escapeHtml(checkOut)}
                </strong>

            </div>

            <div class="detail-box">

                <span>
                    Guests
                </span>

                <strong>
                    ${adults} Adults
                    •
                    ${children} Children
                </strong>

            </div>

            <div class="detail-box">

                <span>
                    Total
                </span>

                <strong>
                    $${amount.toFixed(2)}
                </strong>

            </div>

            <div class="detail-box">

                <span>
                    Reservation Status
                </span>

                <strong>
                    ${escapeHtml(
                        formatStatus(status)
                    )}
                </strong>

            </div>

            <div class="detail-box">

                <span>
                    Payment Status
                </span>

                <strong>
                    ${escapeHtml(
                        formatStatus(payment)
                    )}
                </strong>

            </div>

        </div>

        <div
            style="
                display:flex;
                gap:8px;
                margin-top:15px;
            "
        >

            ${
                payment.toLowerCase() !== "paid"
                &&
                ![
                    "cancelled",
                    "canceled"
                ].includes(
                    status.toLowerCase()
                )
                ? `
                    <a
                        href="../payment/create.php?reservation_id=${Number(reservation.id)}"
                        class="btn btn-primary"
                        style="flex:1"
                    >
                        <i class="fa-solid fa-credit-card"></i>
                        Pay Now
                    </a>
                `
                : ""
            }

        </div>
    `;

        openModal();
    }


    /* ==========================================================================
       ESCAPE HTML
    ========================================================================== */

    function escapeHtml(
        value
    ) {

        return String(value)
            .replace(
                /&/g,
                "&amp;"
            )
            .replace(
                /</g,
                "&lt;"
            )
            .replace(
                />/g,
                "&gt;"
            )
            .replace(
                /"/g,
                "&quot;"
            )
            .replace(
                /'/g,
                "&#039;"
            );
    }

    function formatStatus(
        value
    ) {

        return String(value)
            .replace(
                /_/g,
                " "
            )
            .replace(
                /\b\w/g,
                function(char) {
                    return char.toUpperCase();
                }
            );
    }


    /* ==========================================================================
       RESERVATION ACTIONS
    ========================================================================== */

    document
        .querySelectorAll(
            '[data-action="details"]'
        )
        .forEach(
            function(button) {

                button.addEventListener(
                    "click",
                    function() {

                        showReservationDetails(
                            button.dataset.id
                        );
                    }
                );
            }
        );


    document
        .querySelectorAll(
            '[data-action="cancel"]'
        )
        .forEach(
            function(button) {

                button.addEventListener(
                    "click",
                    async function() {

                        const id =
                            button.dataset.id;

                        if (!id) {
                            return;
                        }

                        const confirmed =
                            window.confirm(
                                "Are you sure you want to cancel this reservation?"
                            );

                        if (!confirmed) {
                            return;
                        }

                        const original =
                            button.innerHTML;

                        button.disabled =
                            true;

                        button.innerHTML =
                            '<i class="fa-solid fa-spinner fa-spin"></i>';

                        try {

                            const response =
                                await fetch(
                                    "cancel_reservation.php", {
                                        method: "POST",

                                        headers: {
                                            "Content-Type": "application/x-www-form-urlencoded",

                                            "X-Requested-With": "XMLHttpRequest"
                                        },

                                        body: new URLSearchParams({
                                            reservation_id: id,

                                            csrf_token: csrfToken
                                        })
                                    }
                                );

                            const data =
                                await response.json();

                            if (
                                data.success
                            ) {

                                showToast(
                                    data.message ||
                                    "Reservation cancelled."
                                );

                                setTimeout(
                                    function() {
                                        window.location.reload();
                                    },
                                    700
                                );

                            } else {

                                throw new Error(
                                    data.message ||
                                    "Unable to cancel reservation."
                                );
                            }

                        } catch (error) {

                            button.disabled =
                                false;

                            button.innerHTML =
                                original;

                            showToast(
                                error.message ||
                                "Unable to cancel reservation."
                            );
                        }
                    }
                );
            }
        );


    /* ==========================================================================
       BACK TO TOP
    ========================================================================== */

    const backTop =
        document.getElementById(
            "backTop"
        );

    function updateBackTop() {

        if (!backTop) {
            return;
        }

        if (
            window.scrollY > 450
        ) {

            backTop.classList.add(
                "show"
            );

        } else {

            backTop.classList.remove(
                "show"
            );
        }
    }

    window.addEventListener(
        "scroll",
        updateBackTop, {
            passive: true
        }
    );

    if (backTop) {

        backTop.addEventListener(
            "click",
            function() {

                window.scrollTo({
                    top: 0,
                    behavior: "smooth"
                });

            }
        );
    }


    /* ==========================================================================
       SCROLL REVEAL
    ========================================================================== */

    const revealElements =
        document.querySelectorAll(
            ".stat-card, .hotel-card, .reservation"
        );

    const revealObserver =
        new IntersectionObserver(
            function(entries) {

                entries.forEach(
                    function(entry) {

                        if (
                            entry.isIntersecting
                        ) {

                            entry.target.classList.add(
                                "reveal"
                            );

                            revealObserver.unobserve(
                                entry.target
                            );
                        }
                    }
                );

            }, {
                threshold: .12
            }
        );

    revealElements.forEach(
        function(element) {

            revealObserver.observe(
                element
            );
        }
    );


    /* ==========================================================================
       IMAGE FALLBACK
    ========================================================================== */

    document
        .querySelectorAll(
            ".hotel-image img"
        )
        .forEach(
            function(image) {

                image.addEventListener(
                    "error",
                    function() {

                        image.src =
                            "https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=1400&q=80";

                    }
                );
            }
        );


    /* ==========================================================================
       ESC KEY
    ========================================================================== */

    document.addEventListener(
        "keydown",
        function(event) {

            if (
                event.key === "Escape"
            ) {

                mobileMenu?.classList.remove(
                    "show"
                );

                notificationPanel?.classList.remove(
                    "show"
                );

                closeModal();

                document.body.classList.remove(
                    "menu-open"
                );
            }
        }
    );
    </script>

</body>

</html>
