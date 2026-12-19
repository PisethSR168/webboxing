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

$userId = (int)($user["id"] ?? 0);

if ($userId <= 0) {
    header("Location: ../auth/login.php");
    exit;
}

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
        return "https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=1200&q=85";
    }

    if (preg_match('~^https?://~i', $image)) {
        return $image;
    }

    return "../uploads/hotels/" . rawurlencode(basename($image));
}

/*
|--------------------------------------------------------------------------
| DEFAULT VALUES
|--------------------------------------------------------------------------
*/

$hotelId = (int)($_GET["hotel_id"] ?? $_POST["hotel_id"] ?? 0);
$roomId  = (int)($_GET["room_id"] ?? $_POST["room_id"] ?? 0);

$checkIn = (string)($_GET["check_in"] ?? $_POST["check_in"] ?? "");
$checkOut = (string)($_GET["check_out"] ?? $_POST["check_out"] ?? "");

$adults = max(
    1,
    (int)($_GET["adults"] ?? $_POST["adults"] ?? 1)
);

$children = max(
    0,
    (int)($_GET["children"] ?? $_POST["children"] ?? 0)
);

$notes = trim(
    (string)($_POST["notes"] ?? "")
);

$error = "";
$success = "";

/*
|--------------------------------------------------------------------------
| CSRF TOKEN
|--------------------------------------------------------------------------
*/

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] =
        bin2hex(random_bytes(32));
}

$csrfToken =
    $_SESSION["csrf_token"];

/*
|--------------------------------------------------------------------------
| LOAD HOTELS
|--------------------------------------------------------------------------
*/

$hotels = [];

try {

    $stmt = $pdo->query("
        SELECT
            h.id,
            h.name,
            h.city,
            h.address,
            h.description,
            h.image,

            COUNT(rm.id) AS room_count,

            MIN(rm.price) AS starting_price

        FROM hotels h

        LEFT JOIN rooms rm
            ON rm.hotel_id = h.id

        WHERE h.status = 'active'

        GROUP BY
            h.id,
            h.name,
            h.city,
            h.address,
            h.description,
            h.image

        ORDER BY h.name ASC
    ");

    $hotels =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log(
        "Booking hotels: " .
        $e->getMessage()
    );

    $error =
        "Unable to load hotels.";
}

/*
|--------------------------------------------------------------------------
| SELECTED HOTEL
|--------------------------------------------------------------------------
*/

$selectedHotel = null;

// Booking starts with the property already chosen. If an older link does not
// pass hotel_id, fall back to the first active property instead of asking again.
if ($hotelId <= 0 && !empty($hotels)) {
    $hotelId = (int)$hotels[0]["id"];
}

if ($hotelId > 0) {

    try {

        $stmt = $pdo->prepare("
            SELECT
                id,
                name,
                city,
                address,
                description,
                phone,
                email,
                image,
                status

            FROM hotels

            WHERE id = ?

            AND status = 'active'

            LIMIT 1
        ");

        $stmt->execute([
            $hotelId
        ]);

        $selectedHotel =
            $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$selectedHotel) {

            $hotelId = 0;

        }

    } catch (PDOException $e) {

        error_log(
            "Selected hotel: " .
            $e->getMessage()
        );
    }
}

/*
|--------------------------------------------------------------------------
| LOAD ROOMS
|--------------------------------------------------------------------------
*/

$rooms = [];

if ($hotelId > 0) {

    try {

        $stmt = $pdo->prepare("
            SELECT
                rm.id,
                rm.hotel_id,
                rm.room_number,
                rm.room_type,
                rm.price,
                rm.capacity,
                rm.status,
                rm.description

            FROM rooms rm

            WHERE rm.hotel_id = ?

            ORDER BY
                rm.room_number ASC
        ");

        $stmt->execute([
            $hotelId
        ]);

        $rooms =
            $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {

        error_log(
            "Booking rooms: " .
            $e->getMessage()
        );
    }
}

/*
|--------------------------------------------------------------------------
| SELECTED ROOM
|--------------------------------------------------------------------------
*/

// If the user arrived from a hotel page without a room_id, preselect the
// first room that can be booked. The user will not need to select it again.
if ($roomId <= 0 && !empty($rooms)) {
    foreach ($rooms as $candidateRoom) {
        $candidateStatus = strtolower((string)($candidateRoom["status"] ?? ""));
        if (!in_array($candidateStatus, ["booked", "occupied", "maintenance", "inactive", "unavailable"], true)) {
            $roomId = (int)$candidateRoom["id"];
            break;
        }
    }
}

$selectedRoom = null;

if ($roomId > 0) {

    try {

        $stmt = $pdo->prepare("
            SELECT
                rm.id,
                rm.hotel_id,
                rm.room_number,
                rm.room_type,
                rm.price,
                rm.capacity,
                rm.status,
                rm.description,

                h.name AS hotel_name,
                h.city AS hotel_city,
                h.address AS hotel_address,
                h.image AS hotel_image

            FROM rooms rm

            INNER JOIN hotels h
                ON h.id = rm.hotel_id

            WHERE rm.id = ?

            AND h.status = 'active'

            LIMIT 1
        ");

        $stmt->execute([
            $roomId
        ]);

        $selectedRoom =
            $stmt->fetch(PDO::FETCH_ASSOC);

        if ($selectedRoom) {

            $hotelId =
                (int)$selectedRoom["hotel_id"];

        } else {

            $roomId = 0;
        }

    } catch (PDOException $e) {

        error_log(
            "Selected room: " .
            $e->getMessage()
        );
    }
}

/*
|--------------------------------------------------------------------------
| PROCESS BOOKING
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    /*
    |--------------------------------------------------------------------------
    | CSRF CHECK
    |--------------------------------------------------------------------------
    */

    $postedToken =
        (string)($_POST["csrf_token"] ?? "");

    if (
        !hash_equals(
            $_SESSION["csrf_token"],
            $postedToken
        )
    ) {

        $error =
            "Invalid request. Please try again.";

    } else {

        /*
        |--------------------------------------------------------------------------
        | BASIC VALIDATION
        |--------------------------------------------------------------------------
        */

        $hotelId =
            (int)($_POST["hotel_id"] ?? 0);

        $roomId =
            (int)($_POST["room_id"] ?? 0);

        $checkIn =
            trim(
                (string)($_POST["check_in"] ?? "")
            );

        $checkOut =
            trim(
                (string)($_POST["check_out"] ?? "")
            );

        $adults =
            max(
                1,
                min(10, (int)($_POST["adults"] ?? 1))
            );

        $children =
            max(
                0,
                min(10, (int)($_POST["children"] ?? 0))
            );

        $notes =
            trim(
                (string)($_POST["notes"] ?? "")
            );

        /*
        |--------------------------------------------------------------------------
        | DATE VALIDATION
        |--------------------------------------------------------------------------
        */

        $today =
            new DateTimeImmutable(
                "today"
            );

        $checkInDate = null;
        $checkOutDate = null;

        try {

            $checkInDate =
                new DateTimeImmutable(
                    $checkIn
                );

            $checkOutDate =
                new DateTimeImmutable(
                    $checkOut
                );

        } catch (Exception $e) {

            $error =
                "Please select valid dates.";
        }

        if ($error === "") {

            if (
                $checkInDate < $today
            ) {

                $error =
                    "Check-in date cannot be in the past.";
            }

            elseif (
                $checkOutDate <= $checkInDate
            ) {

                $error =
                    "Check-out date must be after check-in date.";
            }
        }

        /*
        |--------------------------------------------------------------------------
        | ROOM VALIDATION
        |--------------------------------------------------------------------------
        */

        if (
            $error === "" &&
            $roomId <= 0
        ) {

            $error =
                "Please select a room.";
        }

        /*
        |--------------------------------------------------------------------------
        | LOAD ROOM AGAIN
        |--------------------------------------------------------------------------
        */

        $bookingRoom = null;

        if (
            $error === "" &&
            $roomId > 0
        ) {

            try {

                $stmt = $pdo->prepare("
                    SELECT
                        rm.id,
                        rm.hotel_id,
                        rm.room_number,
                        rm.room_type,
                        rm.price,
                        rm.capacity,
                        rm.status,

                        h.name AS hotel_name

                    FROM rooms rm

                    INNER JOIN hotels h
                        ON h.id = rm.hotel_id

                    WHERE rm.id = ?

                    AND h.id = ?

                    AND h.status = 'active'

                    LIMIT 1
                ");

                $stmt->execute([
                    $roomId,
                    $hotelId
                ]);

                $bookingRoom =
                    $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$bookingRoom) {

                    $error =
                        "Selected room was not found.";
                }

            } catch (PDOException $e) {

                error_log(
                    "Booking room validation: " .
                    $e->getMessage()
                );

                $error =
                    "Unable to validate the selected room.";
            }
        }

        /*
        |--------------------------------------------------------------------------
        | CAPACITY CHECK
        |--------------------------------------------------------------------------
        */

        if (
            $error === "" &&
            $bookingRoom
        ) {

            $capacity =
                (int)$bookingRoom["capacity"];

            $guests =
                $adults + $children;

            if (
                $capacity > 0 &&
                $guests > $capacity
            ) {

                $error =
                    "This room can accommodate only " .
                    $capacity .
                    " guest(s).";
            }
        }

        /*
        |--------------------------------------------------------------------------
        | ROOM STATUS CHECK
        |--------------------------------------------------------------------------
        */

        if (
            $error === "" &&
            $bookingRoom
        ) {

            $roomStatus =
                strtolower(
                    (string)$bookingRoom["status"]
                );

            $unavailableStatuses = [
                "maintenance",
                "inactive",
                "unavailable"
            ];

            if (
                in_array(
                    $roomStatus,
                    $unavailableStatuses,
                    true
                )
            ) {

                $error =
                    "This room is currently unavailable.";
            }
        }

        /*
        |--------------------------------------------------------------------------
        | CHECK EXISTING RESERVATION
        |--------------------------------------------------------------------------
        |
        | Overlap:
        |
        | existing.check_in < new.check_out
        | AND
        | existing.check_out > new.check_in
        |
        */

        if (
            $error === ""
        ) {

            try {

                $stmt = $pdo->prepare("
                    SELECT
                        id

                    FROM reservations

                    WHERE room_id = ?

                    AND status IN (
                        'unpaid',
                        'pending',
                        'confirmed',
                        'checked_in'
                    )

                    AND check_in < ?

                    AND check_out > ?

                    LIMIT 1
                ");

                $stmt->execute([
                    $roomId,
                    $checkOut,
                    $checkIn
                ]);

                $existingReservation =
                    $stmt->fetch(
                        PDO::FETCH_ASSOC
                    );

                if ($existingReservation) {

                    $error =
                        "Sorry, this room is already booked for the selected dates.";
                }

            } catch (PDOException $e) {

                error_log(
                    "Availability check: " .
                    $e->getMessage()
                );

                $error =
                    "Unable to check room availability.";
            }
        }

        /*
        |--------------------------------------------------------------------------
        | INSERT RESERVATION
        |--------------------------------------------------------------------------
        */

        if (
            $error === ""
        ) {

            try {

                /*
                |--------------------------------------------------------------------------
                | Calculate nights
                |--------------------------------------------------------------------------
                */

                $nights =
                    (int)$checkInDate
                        ->diff($checkOutDate)
                        ->days;

                if ($nights < 1) {
                    $nights = 1;
                }

                $price =
                    (float)$bookingRoom["price"];

                $totalAmount =
                    $price * $nights;

                /*
                |--------------------------------------------------------------------------
                | Transaction
                |--------------------------------------------------------------------------
                */

                $pdo->beginTransaction();

                /*
                |--------------------------------------------------------------------------
                | Re-check availability inside transaction
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    SELECT
                        id

                    FROM reservations

                    WHERE room_id = ?

                    AND status IN (
                        'unpaid',
                        'pending',
                        'confirmed',
                        'checked_in'
                    )

                    AND check_in < ?

                    AND check_out > ?

                    LIMIT 1

                    FOR UPDATE
                ");

                $stmt->execute([
                    $roomId,
                    $checkOut,
                    $checkIn
                ]);

                if (
                    $stmt->fetch(
                        PDO::FETCH_ASSOC
                    )
                ) {

                    throw new RuntimeException(
                        "This room has just been booked by another user."
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | INSERT
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    INSERT INTO reservations (
                        user_id,
                        room_id,
                        check_in,
                        check_out,
                        adults,
                        children,
                        status,
                        payment_status,
                        total_amount,
                        notes,
                        created_at
                    )

                    VALUES (
                        ?,
                        ?,
                        ?,
                        ?,
                        ?,
                        ?,
                        'pending',
                        'unpaid',
                        ?,
                        ?,
                        CURRENT_TIMESTAMP
                    )
                ");

                $stmt->execute([
                    $userId,
                    $roomId,
                    $checkIn,
                    $checkOut,
                    $adults,
                    $children,
                    $totalAmount,
                    $notes !== ""
                        ? $notes
                        : null
                ]);

                $reservationId =
                    (int)$pdo->lastInsertId();

                wbNotify($pdo,$userId,'booking:'.$reservationId.':pending','Booking submitted','Reservation #'.$reservationId.' is waiting for payment review.',$reservationId);
                $deskHotel=$pdo->prepare('SELECT hotel_id FROM rooms WHERE id=?');$deskHotel->execute([$roomId]);
                wbNotifyDesk($pdo,(int)$deskHotel->fetchColumn(),'desk:booking:'.$reservationId,'New booking','A guest booked reservation #'.$reservationId.'.',$reservationId);
                $pdo->commit();

                /*
                |--------------------------------------------------------------------------
                | Redirect to Bakong KHQR payment
                |--------------------------------------------------------------------------
                | The payment page/server must load the amount from reservations.total_amount
                | using reservation_id. Never trust an amount submitted by the browser.
                */

                $_SESSION["pending_reservation_id"] = $reservationId;

                header(
                    "Location: ../payment/create.php?reservation_id=" .
                    urlencode((string)$reservationId)
                );

                exit;

            } catch (
                Throwable $e
            ) {

                if (
                    $pdo->inTransaction()
                ) {

                    $pdo->rollBack();
                }

                error_log(
                    "Create reservation: " .
                    $e->getMessage()
                );

                $error =
                    "Unable to create reservation. Please try again.";
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| SELECTED ROOM AFTER POST / GET
|--------------------------------------------------------------------------
*/

if (
    $roomId > 0 &&
    !$selectedRoom
) {

    try {

        $stmt = $pdo->prepare("
            SELECT
                rm.id,
                rm.hotel_id,
                rm.room_number,
                rm.room_type,
                rm.price,
                rm.capacity,
                rm.status,
                rm.description,

                h.name AS hotel_name,
                h.city AS hotel_city,
                h.address AS hotel_address,
                h.image AS hotel_image

            FROM rooms rm

            INNER JOIN hotels h
                ON h.id = rm.hotel_id

            WHERE rm.id = ?

            AND h.status = 'active'

            LIMIT 1
        ");

        $stmt->execute([
            $roomId
        ]);

        $selectedRoom =
            $stmt->fetch(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {

        error_log(
            "Booking selected room reload: " .
            $e->getMessage()
        );
    }
}

/*
|--------------------------------------------------------------------------
| IMAGE
|--------------------------------------------------------------------------
*/

$bookingImage = hotelImageUrl(
    $selectedRoom["hotel_image"]
        ?? $selectedHotel["image"]
        ?? null
);

$mapLocation = "";
foreach ([
    $selectedRoom["hotel_address"] ?? null,
    $selectedHotel["address"] ?? null,
    $selectedRoom["hotel_city"] ?? null,
    $selectedHotel["city"] ?? null,
] as $locationCandidate) {
    if (trim((string)$locationCandidate) !== "") {
        $mapLocation = trim((string)$locationCandidate);
        break;
    }
}

$mapEmbedUrl = $mapLocation !== ""
    ? "https://www.google.com/maps?q=" . rawurlencode($mapLocation) . "&output=embed"
    : "";

$mapOpenUrl = $mapLocation !== ""
    ? "https://www.google.com/maps/search/?api=1&query=" . rawurlencode($mapLocation)
    : "";

/*
|--------------------------------------------------------------------------
| USER
|--------------------------------------------------------------------------
*/

$userName =
    $user["name"]
    ?? $user["email"]
    ?? "User";

$userInitial =
    strtoupper(
        substr(
            (string)$userName,
            0,
            1
        )
    );

?>
<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        We Booking - Book Room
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

        --red: #dc2626;

        --orange: #f97316;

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

        line-height:
            1.5;
    }

    a {
        color: inherit;
        text-decoration: none;
    }

    button,
    input,
    select,
    textarea {
        font-family: inherit;
    }

    .container {

        width:
            min(1200px,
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
            blur(14px);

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

        display:
            flex;

        align-items:
            center;

        justify-content:
            center;

        border-radius:
            13px;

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
            24px;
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
            4px 13px 4px 4px;

        background:
            var(--surface);

        border:
            1px solid var(--border);

        border-radius:
            50px;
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

        font-size:
            13px;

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
       PAGE
    ===================================================== */

    .page {

        padding:
            45px 0 80px;
    }

    .page-header {

        margin-bottom:
            25px;
    }

    .page-header h1 {

        font-size:
            clamp(28px,
                4vw,
                42px);

        font-weight:
            800;

        letter-spacing:
            -1px;
    }

    .page-header p {

        margin-top:
            7px;

        color:
            var(--muted);

        font-size:
            13px;
    }

    .booking-steps {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 12px;
        margin: 0 0 24px;
    }

    .booking-step {
        display: flex;
        align-items: center;
        gap: 11px;
        padding: 13px 15px;
        border: 1px solid var(--border);
        border-radius: 14px;
        background: rgba(255, 255, 255, .88);
        color: var(--muted);
        font-size: 11px;
        font-weight: 700;
    }

    .booking-step span {
        display: grid;
        place-items: center;
        width: 29px;
        height: 29px;
        flex: 0 0 29px;
        border-radius: 50%;
        background: #e2e8f0;
        color: var(--ink-2);
    }

    .booking-step.active {
        border-color: #bfdbfe;
        color: var(--primary);
        background: var(--surface-3);
    }

    .booking-step.active span {
        color: #fff;
        background: var(--primary);
        box-shadow: 0 7px 16px rgba(37, 99, 235, .25);
    }

    .trust-row {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 10px;
        margin-top: 16px;
    }

    .trust-item {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        padding: 10px;
        border-radius: 11px;
        color: var(--ink-2);
        background: var(--surface-2);
        font-size: 10px;
        font-weight: 700;
    }

    .trust-item i {
        color: var(--green);
    }

    /* =====================================================
       ALERT
    ===================================================== */

    .alert {

        margin-bottom:
            22px;

        padding:
            15px 18px;

        border-radius:
            14px;

        font-size:
            13px;

        font-weight:
            700;

        display:
            flex;

        align-items:
            center;

        gap:
            10px;
    }

    .alert-error {

        background:
            #fee2e2;

        color:
            #991b1b;

        border:
            1px solid #fecaca;
    }

    /* =====================================================
       LAYOUT
    ===================================================== */

    .booking-layout {

        display:
            grid;

        grid-template-columns:
            minmax(0, 1.5fr) minmax(320px, .8fr);

        gap:
            25px;

        align-items:
            start;
    }

    /* =====================================================
       CARD
    ===================================================== */

    .card {

        background:
            var(--surface);

        border:
            1px solid var(--border);

        border-radius:
            var(--radius);

        box-shadow:
            var(--shadow);
    }

    .card-header {

        padding:
            22px 24px;

        border-bottom:
            1px solid var(--border);
    }

    .card-header h2 {

        font-size:
            18px;

        font-weight:
            800;
    }

    .card-header p {

        margin-top:
            4px;

        font-size:
            11px;

        color:
            var(--muted);
    }

    .card-body {

        padding:
            24px;
    }

    /* =====================================================
       FORM
    ===================================================== */

    .form-grid {

        display:
            grid;

        grid-template-columns:
            repeat(2, 1fr);

        gap:
            17px;
    }

    .form-group {

        display:
            flex;

        flex-direction:
            column;

        gap:
            7px;
    }

    .form-group.full {

        grid-column:
            1 / -1;
    }

    .form-group label {

        font-size:
            11px;

        font-weight:
            800;

        color:
            var(--ink-2);
    }

    .required {

        color:
            var(--red);
    }

    .input,
    .select,
    .textarea {

        width:
            100%;

        border:
            1px solid var(--border);

        background:
            var(--surface-2);

        border-radius:
            12px;

        padding:
            13px 14px;

        outline:
            none;

        color:
            var(--dark);

        font-size:
            13px;

        transition:
            .2s;
    }

    .input:focus,
    .select:focus,
    .textarea:focus {

        border-color:
            var(--primary);

        background:
            var(--surface);

        box-shadow:
            0 0 0 3px rgba(37, 99, 235, .10);
    }

    .textarea {

        min-height:
            100px;

        resize:
            vertical;
    }

    .room-select {

        position:
            relative;
    }

    .room-info {

        display:
            grid;

        grid-template-columns:
            repeat(3, 1fr);

        gap:
            10px;

        margin-top:
            8px;

        font-size:
            10px;

        color:
            var(--muted);
    }

    .room-info span {

        background:
            var(--surface-2);

        border-radius:
            8px;

        padding:
            7px;

        text-align:
            center;
    }

    /* =====================================================
       BUTTON
    ===================================================== */

    .submit-btn {

        width:
            100%;

        border:
            none;

        border-radius:
            13px;

        padding:
            15px;

        color:
            white;

        background:
            var(--primary);

        font-size:
            13px;

        font-weight:
            800;

        cursor:
            pointer;

        transition:
            .2s;

        margin-top:
            5px;
    }

    .submit-btn:hover {

        background:
            var(--primary-dark);

        transform:
            translateY(-1px);
    }

    .submit-btn:disabled {

        opacity:
            .6;

        cursor:
            not-allowed;

        transform:
            none;
    }

    /* =====================================================
       ROOM PREVIEW
    ===================================================== */

    .preview {

        overflow:
            hidden;
    }

    .preview-image {

        height:
            220px;

        position:
            relative;
    }

    .preview-image img {

        width:
            100%;

        height:
            100%;

        object-fit:
            cover;
    }

    .location-card {
        margin: 0 20px 20px;
        overflow: hidden;
        border: 1px solid var(--border);
        border-radius: 18px;
        background: var(--surface);
    }

    .location-map {
        width: 100%;
        height: 230px;
        display: block;
        border: 0;
        background: #e2e8f0;
    }

    .location-details {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        padding: 16px;
    }

    .location-copy {
        min-width: 0;
    }

    .location-copy strong {
        display: block;
        margin-bottom: 4px;
    }

    .location-copy span {
        color: var(--muted);
        font-size: 13px;
    }

    .map-button {
        flex: 0 0 auto;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 11px 14px;
        color: #fff;
        border-radius: 12px;
        background: var(--primary);
        font-size: 13px;
        font-weight: 700;
    }

    .preview-overlay {

        position:
            absolute;

        inset:
            auto 0 0 0;

        padding:
            45px 20px 18px;

        color:
            white;

        background:
            linear-gradient(transparent,
                rgba(15, 23, 42, .85));
    }

    .preview-overlay h2 {

        font-size:
            20px;

        font-weight:
            800;
    }

    .preview-overlay p {

        font-size:
            11px;

        opacity:
            .9;
    }

    .preview-body {

        padding:
            20px;
    }

    .preview-title {

        display:
            flex;

        align-items:
            flex-start;

        justify-content:
            space-between;

        gap:
            15px;
    }

    .preview-title h3 {

        font-size:
            17px;
    }

    .room-badge {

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

        white-space:
            nowrap;
    }

    .preview-location {

        margin-top:
            7px;

        color:
            var(--muted);

        font-size:
            11px;
    }

    .preview-description {

        margin-top:
            15px;

        color:
            var(--muted);

        font-size:
            11px;

        line-height:
            1.7;
    }

    .room-features {

        display:
            grid;

        grid-template-columns:
            repeat(2, 1fr);

        gap:
            8px;

        margin-top:
            18px;
    }

    .room-feature {

        padding:
            10px;

        border-radius:
            10px;

        background:
            var(--surface-2);

        color:
            var(--ink-2);

        font-size:
            10px;
    }

    .room-feature i {

        color:
            var(--primary);

        margin-right:
            5px;
    }

    .price-box {

        display:
            flex;

        align-items:
            center;

        justify-content:
            space-between;

        margin-top:
            20px;

        padding-top:
            17px;

        border-top:
            1px solid var(--border);
    }

    .price-box small {

        display:
            block;

        color:
            var(--muted);

        font-size:
            10px;
    }

    .price-box strong {

        color:
            var(--primary);

        font-size:
            23px;
    }

    /* =====================================================
       CALCULATION
    ===================================================== */

    .summary {

        margin-top:
            20px;

        padding:
            18px;

        border-radius:
            15px;

        background:
            var(--surface-3);

        border:
            1px solid #dbeafe;
    }

    .summary-row {

        display:
            flex;

        justify-content:
            space-between;

        gap:
            15px;

        padding:
            7px 0;

        color:
            var(--ink-2);

        font-size:
            11px;
    }

    .summary-row.total {

        margin-top:
            7px;

        padding-top:
            13px;

        border-top:
            1px solid #bfdbfe;

        color:
            var(--dark);

        font-size:
            14px;

        font-weight:
            800;
    }

    .summary-row.total span:last-child {

        color:
            var(--primary);
    }

    .notice {

        margin-top:
            15px;

        padding:
            12px;

        border-radius:
            11px;

        background:
            var(--surface-2);

        color:
            var(--muted);

        font-size:
            10px;

        line-height:
            1.6;
    }

    /* =====================================================
       EMPTY
    ===================================================== */

    .empty {

        padding:
            45px 20px;

        text-align:
            center;
    }

    .empty i {

        font-size:
            40px;

        color:
            #94a3b8;
    }

    .empty h3 {

        margin-top:
            10px;

        font-size:
            17px;
    }

    .empty p {

        margin-top:
            5px;

        color:
            var(--muted);

        font-size:
            12px;
    }

    .empty a {

        display:
            inline-flex;

        margin-top:
            18px;

        padding:
            11px 17px;

        border-radius:
            10px;

        background:
            var(--primary);

        color:
            white;

        font-size:
            11px;

        font-weight:
            800;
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
            45px 0 25px;
    }

    .footer-inner {

        display:
            flex;

        justify-content:
            space-between;

        gap:
            20px;
    }

    .footer-inner p {

        color:
            #94a3b8;

        font-size:
            11px;
    }

    .footer-bottom {

        margin-top:
            25px;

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

    @media (max-width: 1000px) {

        .booking-layout {

            grid-template-columns:
                1fr;
        }

        .preview {

            order:
                -1;
        }

        .nav-links {

            gap:
                14px;
        }
    }

    @media (max-width: 760px) {

        .container {

            width:
                min(100% - 24px,
                    700px);
        }

        .nav-inner {

            min-height:
                68px;
        }

        .nav-links {

            display:
                none;
        }

        .profile-name {

            display:
                none;
        }

        .page {

            padding-top:
                30px;
        }

        .booking-steps {
            grid-template-columns: 1fr;
            gap: 8px;
        }

        .booking-step {
            padding: 10px 12px;
        }

        .trust-row {
            grid-template-columns: 1fr;
        }

        .form-grid {

            grid-template-columns:
                1fr;
        }

        .form-group.full {

            grid-column:
                auto;
        }

        .card-header,
        .card-body {

            padding:
                18px;
        }

        .preview-image {

            height:
                200px;
        }

        .location-card {
            margin: 0 16px 18px;
        }

        .location-map {
            height: 210px;
        }

        .location-details {
            align-items: stretch;
            flex-direction: column;
        }
    }

    @media (max-width: 480px) {

        .logo {

            font-size:
                18px;
        }

        .logo-icon {

            width:
                38px;

            height:
                38px;
        }

        .page-header h1 {

            font-size:
                28px;
        }

        .room-info {

            grid-template-columns:
                1fr;
        }

        .room-features {

            grid-template-columns:
                1fr;
        }

        .preview-title {

            flex-direction:
                column;
        }

        .preview-overlay h2 {

            font-size:
                17px;
        }

        .footer-inner {

            flex-direction:
                column;
        }
    }

    .travel-hero {
        position: relative;
        overflow: hidden;
        min-height: 265px;
        margin: 0 0 25px;
        padding: 34px;
        border-radius: 25px;
        background: linear-gradient(90deg, #08245be8 0%, #0d3d818f 48%, #0d3d810a 100%), url('<?= e($bookingImage) ?>') center/cover;
        color: #fff;
        box-shadow: 0 18px 38px rgba(20, 47, 93, .16);
        animation: heroIn .65s ease both
    }

    .travel-hero:after {
        content: "";
        position: absolute;
        right: -40px;
        top: -60px;
        width: 230px;
        height: 230px;
        border: 1px solid #ffffff8c;
        border-radius: 50%;
        animation: floatRing 7s ease-in-out infinite
    }

    .travel-hero>* {
        position: relative;
        z-index: 1
    }

    .travel-tag {
        display: inline-flex;
        padding: 6px 10px;
        border-radius: 99px;
        background: #ffffff2b;
        font-size: 10px;
        font-weight: 800;
        letter-spacing: .06em
    }

    .travel-hero h2 {
        max-width: 520px;
        margin: 13px 0 7px;
        font-size: 36px;
        line-height: 1.1;
        letter-spacing: -.05em
    }

    .travel-hero h2 span {
        color: #ffd05a
    }

    .travel-hero p {
        max-width: 425px;
        margin: 0;
        color: #e3efff;
        font-size: 12px
    }

    .travel-points {
        display: flex;
        gap: 9px;
        flex-wrap: wrap;
        margin-top: 20px
    }

    .travel-points span {
        padding: 8px 10px;
        border: 1px solid #ffffff38;
        border-radius: 9px;
        background: #ffffff1c;
        font-size: 10px;
        font-weight: 700
    }

    .quick-hotels {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin: -6px 0 24px
    }

    .quick-hotels>a {
        display: flex;
        align-items: center;
        gap: 9px;
        padding: 8px 11px;
        border: 1px solid var(--border);
        border-radius: 11px;
        background: var(--surface);
        box-shadow: 0 7px 17px rgba(15, 23, 42, .05);
        font-size: 10px;
        font-weight: 750;
        transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease
    }

    .quick-hotels>a:hover {
        transform: translateY(-4px);
        border-color: #b9d2ff;
        box-shadow: 0 14px 25px rgba(37, 99, 235, .15)
    }

    .quick-hotels img {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        object-fit: cover
    }

    .quick-hotels small {
        display: block;
        margin-top: 2px;
        color: var(--muted);
        font-size: 9px;
        font-weight: 600
    }

    .booking-layout {
        align-items: start
    }

    .booking-layout>.card {
        border-radius: 24px;
        box-shadow: 0 16px 42px rgba(15, 23, 42, .08);
        animation: cardUp .55s ease both
    }

    .booking-layout>.card:nth-child(2) {
        animation-delay: .09s
    }

    .card-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        background: linear-gradient(145deg, #f8fbff, #fff)
    }

    .start-over {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 8px 10px;
        border: 1px solid #dbe7f8;
        border-radius: 9px;
        color: #45617f;
        background: var(--surface);
        font-size: 10px;
        font-weight: 800;
        white-space: nowrap
    }

    .start-over:hover {
        color: #1d4ed8;
        border-color: #a9c9fa;
        background: #f4f8ff
    }

    .summary {
        border: 1px solid #dbeafe;
        border-radius: 16px;
        background: linear-gradient(135deg, #f6f9ff, #fff)
    }

    .stay-summary {
        display: flex;
        align-items: flex-start;
        gap: 8px;
        margin-top: 12px;
        padding: 11px 12px;
        border-radius: 12px;
        background: #effcf9;
        color: #0f766e;
        font-size: 10px;
        line-height: 1.45
    }

    .stay-summary i {
        margin-top: 1px
    }

    .booking-feedback {
        display: flex;
        align-items: flex-start;
        gap: 8px;
        margin-top: 13px;
        padding: 10px 12px;
        border-radius: 10px;
        background: var(--surface-3);
        color: #23528c;
        font-size: 10px;
        font-weight: 650;
        line-height: 1.45
    }

    .booking-feedback i {
        margin-top: 1px
    }

    .booking-feedback.good {
        background: #ecfdf5;
        color: #047857
    }

    .booking-feedback.warn {
        background: #fff7ed;
        color: #a34b05
    }

    .submit-btn {
        position: relative;
        overflow: hidden;
        background: linear-gradient(135deg, #2f7df5, #1555d6);
        box-shadow: 0 12px 24px rgba(37, 99, 235, .28)
    }

    .submit-btn:before {
        content: "";
        position: absolute;
        top: 0;
        left: -120%;
        width: 80%;
        height: 100%;
        transform: skewX(-22deg);
        background: linear-gradient(90deg, transparent, #ffffff75, transparent);
        transition: left .65s ease
    }

    .submit-btn:hover:before {
        left: 130%
    }

    .preview {
        position: sticky;
        top: 94px
    }

    .room-info span {
        transition: transform .2s ease
    }

    .room-info span:hover {
        transform: translateY(-2px)
    }

    @keyframes heroIn {
        from {
            opacity: 0;
            transform: translateY(12px)
        }

        to {
            opacity: 1;
            transform: none
        }
    }

    @keyframes cardUp {
        from {
            opacity: 0;
            transform: translateY(18px)
        }

        to {
            opacity: 1;
            transform: none
        }
    }

    @keyframes floatRing {
        50% {
            transform: translate(-8px, 14px) scale(1.04)
        }
    }

    @media(max-width:620px) {
        .travel-hero {
            min-height: 230px;
            padding: 25px
        }

        .travel-hero h2 {
            font-size: 28px
        }

        .quick-hotels {
            flex-wrap: nowrap;
            overflow: auto;
            padding-bottom: 4px
        }

        .quick-hotels>a {
            min-width: 165px
        }

        .card-header {
            align-items: flex-start
        }

        .start-over {
            padding: 7px
        }

        .preview {
            position: static
        }
    }

    /* Premium hotel and room selectors */
    .hotel-picker {
        margin: 0 0 28px;
        padding: 22px;
        border: 1px solid #e2eaf5;
        border-radius: 22px;
        background: linear-gradient(145deg, #fff 0%, #f7faff 100%);
        box-shadow: 0 12px 32px rgba(15, 35, 70, .055)
    }

    .picker-heading {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        gap: 16px;
        margin-bottom: 17px
    }

    .picker-eyebrow {
        display: block;
        margin-bottom: 6px;
        color: #2563eb;
        font-size: 9px;
        font-weight: 900;
        letter-spacing: .14em
    }

    .picker-heading h2 {
        font-size: 20px;
        font-weight: 850;
        letter-spacing: -.6px;
        color: #10213e
    }

    .picker-heading p {
        margin-top: 4px;
        color: #718096;
        font-size: 11px
    }

    .picker-count {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 9px 12px;
        border: 1px solid #dbeafe;
        border-radius: 99px;
        background: var(--surface-3);
        color: #2459b5;
        font-size: 10px;
        font-weight: 800;
        white-space: nowrap
    }

    .quick-hotels {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 13px;
        margin: 0
    }

    .hotel-choice {
        position: relative;
        display: flex;
        min-width: 0;
        overflow: hidden;
        align-items: center;
        gap: 11px;
        padding: 9px;
        border: 1px solid #e5eaf2;
        border-radius: 16px;
        background: var(--surface);
        box-shadow: 0 5px 15px rgba(15, 23, 42, .035);
        transition: transform .2s, border-color .2s, box-shadow .2s
    }

    .hotel-choice:hover {
        transform: translateY(-3px);
        border-color: #9fc2fb;
        box-shadow: 0 12px 24px rgba(37, 99, 235, .11)
    }

    .hotel-choice.is-selected {
        border: 1.5px solid #3979e8;
        background: #f5f9ff;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, .08)
    }

    .hotel-choice-image {
        position: relative;
        display: block;
        flex: 0 0 78px;
        width: 78px;
        height: 78px;
        overflow: hidden;
        border-radius: 12px;
        background: #eaf0f8
    }

    .hotel-choice-image img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform .35s
    }

    .hotel-choice:hover .hotel-choice-image img {
        transform: scale(1.06)
    }

    .selected-mark {
        position: absolute;
        left: 5px;
        bottom: 5px;
        display: inline-flex;
        align-items: center;
        gap: 3px;
        padding: 4px 6px;
        border-radius: 99px;
        background: #2563eb;
        color: #fff;
        font-size: 8px;
        font-weight: 800
    }

    .hotel-choice-copy {
        display: flex;
        min-width: 0;
        flex: 1;
        flex-direction: column;
        gap: 4px
    }

    .hotel-choice-copy strong {
        overflow: hidden;
        color: #172b4d;
        font-size: 11px;
        font-weight: 850;
        text-overflow: ellipsis;
        white-space: nowrap
    }

    .hotel-choice-copy small {
        overflow: hidden;
        color: #7b8798;
        font-size: 9px;
        text-overflow: ellipsis;
        white-space: nowrap
    }

    .hotel-choice-price {
        margin-top: 3px;
        color: #8a96a8;
        font-size: 9px
    }

    .hotel-choice-price b {
        color: #1d5fd0;
        font-size: 12px
    }

    .hotel-choice-price em {
        font-style: normal
    }

    .hotel-choice-arrow {
        align-self: flex-start;
        padding: 5px;
        color: #a0aec0;
        font-size: 10px
    }

    .hotel-choice.is-selected .hotel-choice-arrow {
        color: #2563eb
    }

    .room-picker-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin: 14px 0 9px
    }

    .room-picker-heading span {
        color: #263b59;
        font-size: 11px;
        font-weight: 850
    }

    .room-picker-heading small {
        color: #8a96a8;
        font-size: 9px
    }

    .room-choice-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
        margin: 0 0 12px
    }

    .room-choice {
        position: relative;
        display: grid;
        grid-template-columns: 34px minmax(0, 1fr) auto;
        align-items: center;
        gap: 9px;
        width: 100%;
        min-width: 0;
        padding: 12px;
        border: 1px solid #e3eaf3;
        border-radius: 14px;
        background: var(--surface);
        text-align: left;
        cursor: pointer;
        transition: transform .18s, border-color .18s, background .18s, box-shadow .18s
    }

    .room-choice:hover:not(:disabled) {
        transform: translateY(-2px);
        border-color: #9bbcf1;
        box-shadow: 0 8px 18px rgba(37, 99, 235, .08)
    }

    .room-choice.is-selected {
        border: 1.5px solid #3478e8;
        background: #f3f8ff;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, .07)
    }

    .room-choice:disabled {
        cursor: not-allowed;
        opacity: .55;
        background: var(--surface-2)
    }

    .room-choice-icon {
        display: grid;
        place-items: center;
        width: 34px;
        height: 34px;
        border-radius: 10px;
        background: #edf4ff;
        color: #2865c5;
        font-size: 13px
    }

    .room-choice-main {
        display: flex;
        min-width: 0;
        flex-direction: column;
        gap: 4px
    }

    .room-choice-main strong {
        overflow: hidden;
        color: #1d2f4d;
        font-size: 10px;
        font-weight: 850;
        text-overflow: ellipsis;
        white-space: nowrap
    }

    .room-choice-main small {
        color: #8491a3;
        font-size: 8px
    }

    .room-choice-price {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        white-space: nowrap
    }

    .room-choice-price b {
        color: #205fc8;
        font-size: 12px
    }

    .room-choice-price small {
        color: #8793a4;
        font-size: 8px
    }

    .room-choice-status {
        grid-column: 2/4;
        justify-self: start;
        padding: 4px 7px;
        border-radius: 99px;
        font-size: 8px;
        font-weight: 850
    }

    .room-choice-status.is-available {
        background: #eafaf1;
        color: #16804a
    }

    .room-choice-status.is-unavailable {
        background: #fff1f1;
        color: #c24141
    }

    .room-choice-check {
        position: absolute;
        top: 7px;
        right: 7px;
        display: grid;
        place-items: center;
        width: 17px;
        height: 17px;
        border-radius: 50%;
        background: #2563eb;
        color: #fff;
        font-size: 8px
    }

    .room-empty {
        display: flex;
        align-items: center;
        gap: 10px;
        margin: 10px 0;
        padding: 15px;
        border: 1px dashed #cbd5e1;
        border-radius: 12px;
        color: #758399;
        font-size: 11px
    }

    .room-empty i {
        color: #2563eb;
        font-size: 16px
    }

    #roomSelect {
        border-color: #d8e2ef;
        background-color: var(--surface-2);
        font-weight: 700
    }

    @media(max-width:760px) {
        .hotel-picker {
            padding: 16px;
            border-radius: 18px
        }

        .picker-heading {
            align-items: flex-start;
            flex-direction: column
        }

        .quick-hotels {
            grid-template-columns: 1fr 1fr
        }

        .hotel-choice {
            gap: 8px;
            padding: 7px
        }

        .hotel-choice-image {
            flex-basis: 62px;
            width: 62px;
            height: 66px
        }

        .hotel-choice-arrow {
            display: none
        }

        .room-choice-grid {
            grid-template-columns: 1fr
        }
    }

    @media(max-width:440px) {
        .quick-hotels {
            grid-template-columns: 1fr
        }

        .hotel-choice-image {
            flex-basis: 72px;
            width: 72px;
            height: 70px
        }

        .room-picker-heading {
            align-items: flex-start;
            flex-direction: column
        }
    }
    </style>

    <link rel="stylesheet" href="../assets/css/user-modern.css">
    <script src="../assets/js/user-modern.js" defer></script>
</head>

<body>


    <?php
    require_once dirname(__DIR__)
        . "/includes/user-header.php";
    ?>


    <!-- =====================================================
     MAIN
===================================================== -->

    <main class="page">

        <div class="container">

            <div class="page-header">

                <h1>
                    Plan your perfect stay
                </h1>

                <p>
                    Choose a hotel, select your room, and complete your secure booking in a few simple steps.
                </p>

            </div>

            <section class="travel-hero">
                <span class="travel-tag">✈ PLAN · STAY · RELAX</span>
                <h2>Find your next <span>great stay</span></h2>
                <p>Choose a beautiful hotel, select your room, and pay safely with Bakong KHQR.</p>
                <div class="travel-points">
                    <span>✓ Best price</span>
                    <span>✓ Secure payment</span>
                    <span>✓ Easy booking</span>
                </div>
            </section>

            <div class="booking-steps" aria-label="Booking progress">
                <div class="booking-step active">
                    <span>1</span>
                    Choose room and dates
                </div>
                <div class="booking-step">
                    <span>2</span>
                    Pay with Bakong KHQR
                </div>
                <div class="booking-step">
                    <span>3</span>
                    Receive confirmation
                </div>
            </div>


            <?php if ($error !== ""): ?>

            <div class="alert alert-error">

                <i class="fa-solid fa-circle-exclamation"></i>

                <?= e($error) ?>

            </div>

            <?php endif; ?>


            <div class="booking-layout">


                <!-- =================================================
                 FORM
            ================================================= -->

                <section class="card">

                    <div class="card-header">

                        <div class="booking-card-title">
                            <h2>
                                Reservation Details
                            </h2>

                            <p>
                                Please provide your booking information.
                            </p>
                        </div>

                        <a href="booking.php" class="start-over">
                            <i class="fa-solid fa-arrow-rotate-left"></i>
                            Start over
                        </a>

                    </div>


                    <div class="card-body">

                        <form method="POST" id="bookingForm">

                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">


                            <!-- HOTEL + ROOM ARE PRESELECTED FROM THE HOTEL DETAIL PAGE -->
                            <select name="hotel_id" id="hotelSelect" hidden>
                                <option value="<?= (int)$hotelId ?>" selected><?= e($selectedHotel["name"] ?? "") ?>
                                </option>
                            </select>
                            <select name="room_id" id="roomSelect" hidden>
                                <option value="<?= (int)$roomId ?>" selected
                                    data-price="<?= e($selectedRoom["price"] ?? 0) ?>"
                                    data-capacity="<?= (int)($selectedRoom["capacity"] ?? 0) ?>">
                                    <?= e(isset($selectedRoom["room_number"]) ? "Room " . $selectedRoom["room_number"] : "") ?>
                                </option>
                            </select>

                            <?php if ($selectedHotel && $selectedRoom): ?>
                            <div class="selected-stay-card">
                                <div class="selected-stay-image">
                                    <img src="<?= e(hotelImageUrl($selectedHotel['image'] ?? null)) ?>"
                                        alt="<?= e($selectedHotel['name']) ?>">
                                </div>
                                <div class="selected-stay-details">
                                    <span class="selected-stay-kicker"><i class="fa-solid fa-circle-check"></i> HOTEL &
                                        ROOM SELECTED</span>
                                    <h3><?= e($selectedHotel['name']) ?></h3>
                                    <p><i class="fa-solid fa-location-dot"></i>
                                        <?= e($selectedHotel['city'] ?: $selectedHotel['address'] ?: 'Cambodia') ?></p>
                                    <div class="selected-stay-meta">
                                        <span><i class="fa-solid fa-bed"></i> <?= e($selectedRoom['room_type']) ?> ·
                                            Room <?= e($selectedRoom['room_number']) ?></span>
                                        <span><i class="fa-solid fa-users"></i> Up to
                                            <?= (int)$selectedRoom['capacity'] ?> guests</span>
                                    </div>
                                </div>
                                <div class="selected-stay-price">
                                    <strong>$<?= number_format((float)$selectedRoom['price'], 2) ?></strong>
                                    <small>per night</small>
                                </div>
                            </div>
                            <?php else: ?>
                            <div class="alert alert-error">
                                <i class="fa-solid fa-circle-exclamation"></i>
                                No available room was found for this hotel. Please return to the hotel page and choose
                                another property.
                            </div>
                            <?php endif; ?>

                            <style>
                            .selected-stay-card {
                                display: flex;
                                align-items: center;
                                gap: 16px;
                                margin: 0 0 24px;
                                padding: 16px;
                                border: 1px solid #dce8f7;
                                border-radius: 18px;
                                background: linear-gradient(135deg, #f7faff, #fff);
                                box-shadow: 0 8px 24px rgba(25, 65, 120, .06)
                            }

                            .selected-stay-image {
                                flex: 0 0 112px;
                                width: 112px;
                                height: 104px;
                                overflow: hidden;
                                border-radius: 13px;
                                background: #eaf1fb
                            }

                            .selected-stay-image img {
                                width: 100%;
                                height: 100%;
                                object-fit: cover
                            }

                            .selected-stay-details {
                                flex: 1;
                                min-width: 0
                            }

                            .selected-stay-kicker {
                                display: inline-flex;
                                align-items: center;
                                gap: 6px;
                                color: #16804a;
                                font-size: 10px;
                                font-weight: 850;
                                letter-spacing: .08em
                            }

                            .selected-stay-details h3 {
                                margin: 6px 0;
                                color: #172b49;
                                font-size: 19px;
                                font-weight: 850
                            }

                            .selected-stay-details p {
                                margin: 0 0 10px;
                                color: #718096;
                                font-size: 12px
                            }

                            .selected-stay-meta {
                                display: flex;
                                flex-wrap: wrap;
                                gap: 8px 16px;
                                color: #52647d;
                                font-size: 11px
                            }

                            .selected-stay-price {
                                display: flex;
                                flex-direction: column;
                                align-items: flex-end;
                                white-space: nowrap
                            }

                            .selected-stay-price strong {
                                color: #205fc8;
                                font-size: 21px
                            }

                            .selected-stay-price small {
                                color: #8491a3;
                                font-size: 10px
                            }

                            @media(max-width:560px) {
                                .selected-stay-card {
                                    align-items: flex-start;
                                    flex-wrap: wrap
                                }

                                .selected-stay-image {
                                    flex-basis: 82px;
                                    width: 82px;
                                    height: 82px
                                }

                                .selected-stay-details {
                                    min-width: calc(100% - 110px)
                                }

                                .selected-stay-price {
                                    margin-left: 98px;
                                    align-items: flex-start
                                }
                            }
                            </style>

                            <div class="form-grid">

                                <!-- CHECK IN -->

                                <div class="form-group">

                                    <label>

                                        Check-in

                                        <span class="required">
                                            *
                                        </span>

                                    </label>

                                    <input type="date" name="check_in" id="checkIn" class="input"
                                        value="<?= e($checkIn) ?>" min="<?= date("Y-m-d") ?>" required>

                                </div>


                                <!-- CHECK OUT -->

                                <div class="form-group">

                                    <label>

                                        Check-out

                                        <span class="required">
                                            *
                                        </span>

                                    </label>

                                    <input type="date" name="check_out" id="checkOut" class="input"
                                        value="<?= e($checkOut) ?>" min="<?= date("Y-m-d", strtotime("+1 day")) ?>"
                                        required>

                                </div>


                                <!-- ADULTS -->

                                <div class="form-group">

                                    <label>
                                        Adults
                                    </label>

                                    <select name="adults" id="adults" class="select">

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


                                <!-- CHILDREN -->

                                <div class="form-group">

                                    <label>
                                        Children
                                    </label>

                                    <select name="children" id="children" class="select">

                                        <?php
                                    for (
                                        $i = 0;
                                        $i <= 10;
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


                                <!-- NOTES -->

                                <div class="form-group full">

                                    <label>
                                        Special Requests / Notes
                                    </label>

                                    <textarea name="notes" id="notes" class="textarea" maxlength="1000"
                                        placeholder="Example: Late check-in, extra bed, special request..."><?= e($notes) ?></textarea>

                                </div>

                            </div>


                            <!-- SUMMARY -->

                            <div class="summary">

                                <div class="summary-row">

                                    <span>
                                        Price / night
                                    </span>

                                    <strong id="summaryPrice">
                                        $0.00
                                    </strong>

                                </div>


                                <div class="summary-row">

                                    <span>
                                        Number of nights
                                    </span>

                                    <strong id="summaryNights">
                                        0
                                    </strong>

                                </div>


                                <div class="summary-row total">

                                    <span>
                                        Total Amount
                                    </span>

                                    <span id="summaryTotal">
                                        $0.00
                                    </span>

                                </div>

                                <div class="stay-summary" id="staySummary" aria-live="polite">
                                    <i class="fa-solid fa-suitcase-rolling"></i>
                                    <span>Choose your dates to see your stay details.</span>
                                </div>

                            </div>


                            <div class="notice">

                                <i class="fa-solid fa-circle-info"></i>

                                Your reservation starts as
                                <strong>Unpaid</strong>, then you will continue to
                                <strong>Bakong KHQR Payment</strong>. The booking is confirmed only after server-side
                                payment verification.

                            </div>

                            <div id="bookingFeedback" class="booking-feedback" role="status" aria-live="polite">
                                <i class="fa-solid fa-circle-info"></i>
                                <span>Select a hotel, room and dates to see your final total.</span>
                            </div>


                            <br>


                            <button type="submit" class="submit-btn" id="submitButton">

                                <i class="fa-solid fa-qrcode"></i>

                                Continue to Bakong KHQR

                            </button>

                            <div class="trust-row">
                                <div class="trust-item">
                                    <i class="fa-solid fa-lock"></i>
                                    Secure payment
                                </div>
                                <div class="trust-item">
                                    <i class="fa-solid fa-database"></i>
                                    Live availability
                                </div>
                                <div class="trust-item">
                                    <i class="fa-solid fa-circle-check"></i>
                                    Verified confirmation
                                </div>
                            </div>

                        </form>

                    </div>

                </section>


                <!-- =================================================
                 PREVIEW
            ================================================= -->

                <aside class="card preview">

                    <div class="preview-image">

                        <img src="<?= e($bookingImage) ?>" alt="Hotel">

                        <div class="preview-overlay">

                            <h2>
                                We Booking
                            </h2>

                            <p>
                                Comfortable stays. Beautiful memories.
                            </p>

                        </div>

                    </div>


                    <?php if ($selectedRoom): ?>

                    <div class="preview-body">

                        <div class="preview-title">

                            <div>

                                <h3>

                                    <?= e(
                                    $selectedRoom["hotel_name"]
                                ) ?>

                                </h3>

                                <div class="preview-location">

                                    <i class="fa-solid fa-location-dot"></i>

                                    <?= e(
                                    $selectedRoom["hotel_city"]
                                    ?: $selectedRoom["hotel_address"]
                                    ?: "Location unavailable"
                                ) ?>

                                </div>

                            </div>

                            <span class="room-badge">

                                <?= e(
                                ucfirst(
                                    (string)$selectedRoom["status"]
                                )
                            ) ?>

                            </span>

                        </div>


                        <p class="preview-description">

                            Room
                            <?= e(
                            $selectedRoom["room_number"]
                        ) ?>

                            •

                            <?= e(
                            $selectedRoom["room_type"]
                        ) ?>

                            <br>

                            <?= e(
                            $selectedRoom["description"]
                            ?: "Comfortable room with modern facilities for a relaxing stay."
                        ) ?>

                        </p>


                        <div class="room-features">

                            <div class="room-feature">

                                <i class="fa-solid fa-users"></i>

                                Up to

                                <?= (int)$selectedRoom["capacity"] ?>

                                guests

                            </div>


                            <div class="room-feature">

                                <i class="fa-solid fa-bed"></i>

                                <?= e(
                                $selectedRoom["room_type"]
                            ) ?>

                            </div>


                            <div class="room-feature">

                                <i class="fa-solid fa-wifi"></i>

                                Free Wi-Fi

                            </div>


                            <div class="room-feature">

                                <i class="fa-solid fa-shield-halved"></i>

                                Secure

                            </div>

                        </div>


                        <div class="price-box">

                            <div>

                                <small>
                                    Starting from
                                </small>

                                <strong>

                                    $<?= number_format(
                                    (float)$selectedRoom["price"],
                                    2
                                ) ?>

                                </strong>

                            </div>

                            <small>
                                / night
                            </small>

                        </div>

                        <?php if ($mapEmbedUrl !== ""): ?>

                        <div class="location-card">
                            <iframe class="location-map" src="<?= e($mapEmbedUrl) ?>"
                                title="Map location for <?= e($selectedRoom["hotel_name"]) ?>" loading="lazy"
                                referrerpolicy="no-referrer-when-downgrade" allowfullscreen>
                            </iframe>

                            <div class="location-details">
                                <div class="location-copy">
                                    <strong>
                                        <i class="fa-solid fa-location-dot"></i>
                                        Hotel Location
                                    </strong>
                                    <span><?= e($mapLocation) ?></span>
                                </div>

                                <a class="map-button" href="<?= e($mapOpenUrl) ?>" target="_blank"
                                    rel="noopener noreferrer">
                                    <i class="fa-solid fa-diamond-turn-right"></i>
                                    Open Maps
                                </a>
                            </div>
                        </div>

                        <?php endif; ?>

                    </div>

                    <?php else: ?>

                    <div class="empty">

                        <i class="fa-solid fa-bed"></i>

                        <h3>
                            Select a Room
                        </h3>

                        <p>
                            Choose a hotel and room to see
                            booking details here.
                        </p>

                    </div>

                    <?php endif; ?>

                </aside>

            </div>

        </div>

    </main>


    <!-- =====================================================
     FOOTER
===================================================== -->

    <footer>

        <div class="container">

            <div class="footer-inner">

                <div>

                    <strong>
                        We Booking
                    </strong>

                    <p>
                        Explore More. Worry Less.
                    </p>

                </div>

                <div>

                    <p>
                        Hotel Reservation System
                    </p>

                    <p>
                        Cambodia
                    </p>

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
| ELEMENTS
|--------------------------------------------------------------------------
*/

    const hotelSelect =
        document.getElementById("hotelSelect");

    const roomSelect =
        document.getElementById("roomSelect");

    const checkIn =
        document.getElementById("checkIn");

    const checkOut =
        document.getElementById("checkOut");

    const adults =
        document.getElementById("adults");

    const children =
        document.getElementById("children");

    const summaryPrice =
        document.getElementById("summaryPrice");

    const summaryNights =
        document.getElementById("summaryNights");

    const summaryTotal =
        document.getElementById("summaryTotal");

    const bookingForm =
        document.getElementById("bookingForm");

    const submitButton =
        document.getElementById("submitButton");

    const bookingFeedback =
        document.getElementById("bookingFeedback");

    const staySummary =
        document.getElementById("staySummary");
    });


    /*
    |--------------------------------------------------------------------------
    | DATE MINIMUM
    |--------------------------------------------------------------------------
    */

    function updateCheckoutMinimum() {

        if (!checkIn.value) {

            checkOut.min =
                "<?= date("Y-m-d", strtotime("+1 day")) ?>";

            return;
        }

        const date =
            new Date(
                checkIn.value
            );

        date.setDate(
            date.getDate() + 1
        );

        const year =
            date.getFullYear();

        const month =
            String(
                date.getMonth() + 1
            ).padStart(2, "0");

        const day =
            String(
                date.getDate()
            ).padStart(2, "0");

        const minimum =
            year +
            "-" +
            month +
            "-" +
            day;

        checkOut.min =
            minimum;

        if (
            checkOut.value &&
            checkOut.value <= checkIn.value
        ) {

            checkOut.value =
                "";
        }
    }


    /*
    |--------------------------------------------------------------------------
    | CALCULATE NIGHTS
    |--------------------------------------------------------------------------
    */

    function calculateNights() {

        if (
            !checkIn.value ||
            !checkOut.value
        ) {

            return 0;
        }

        const start =
            new Date(
                checkIn.value
            );

        const end =
            new Date(
                checkOut.value
            );

        const difference =
            end - start;

        const nights =
            Math.ceil(
                difference /
                (1000 * 60 * 60 * 24)
            );

        return nights > 0 ?
            nights :
            0;
    }


    /*
    |--------------------------------------------------------------------------
    | UPDATE SUMMARY
    |--------------------------------------------------------------------------
    */

    function updateSummary() {

        const option =
            roomSelect.options[
                roomSelect.selectedIndex
            ];

        let price =
            0;

        if (
            option &&
            option.dataset.price
        ) {

            price =
                parseFloat(
                    option.dataset.price
                ) || 0;
        }

        const nights =
            calculateNights();

        const total =
            price * nights;

        summaryPrice.textContent =
            "$" +
            price.toFixed(2);

        summaryNights.textContent =
            nights;

        summaryTotal.textContent =
            "$" +
            total.toFixed(2);

        updateStaySummary(nights, option, total);

        updateBookingFeedback(
            price,
            nights,
            option
        );
    }

    function updateStaySummary(nights, option, total) {

        if (!staySummary) return;

        if (!option || !option.value || nights <= 0) {
            staySummary.innerHTML =
                '<i class="fa-solid fa-suitcase-rolling"></i><span>Choose your dates to see your stay details.</span>';
            return;
        }

        const guests =
            parseInt(adults.value || "1", 10) +
            parseInt(children.value || "0", 10);

        const capacity = parseInt(option.dataset.capacity || "0", 10);
        const roomLabel = option.textContent.replace(/\s+/g, " ").trim().split("—")[0].trim();
        const capacityText = capacity > 0 ?
            " · " + guests + "/" + capacity + " guests" :
            " · " + guests + " guests";

        staySummary.innerHTML =
            '<i class="fa-solid fa-suitcase-rolling"></i><span><strong>' + roomLabel +
            '</strong> · ' + nights + ' night' + (nights === 1 ? '' : 's') +
            capacityText + ' · <strong>$' + total.toFixed(2) + '</strong></span>';
    }

    function updateBookingFeedback(price, nights, option) {

        if (!bookingFeedback) return;

        if (!hotelSelect.value) {
            bookingFeedback.className = "booking-feedback";
            bookingFeedback.innerHTML =
                '<i class="fa-solid fa-hotel"></i><span>Your selected hotel is ready.</span>';
            return;
        }

        if (!option || !option.value) {
            bookingFeedback.className = "booking-feedback";
            bookingFeedback.innerHTML =
                '<i class="fa-solid fa-bed"></i><span>Your selected room is ready.</span>';
            return;
        }

        if (nights <= 0) {
            bookingFeedback.className = "booking-feedback warn";
            bookingFeedback.innerHTML =
                '<i class="fa-solid fa-calendar-days"></i><span>Select your check-in and check-out dates to calculate the total.</span>';
            return;
        }

        bookingFeedback.className = "booking-feedback good";
        bookingFeedback.innerHTML =
            '<i class="fa-solid fa-circle-check"></i><span>Your stay is ready: ' + nights +
            ' night' + (nights === 1 ? '' : 's') +
            ' at $' + price.toFixed(2) + ' per night.</span>';
    }


    /*
    |--------------------------------------------------------------------------
    | EVENTS
    |--------------------------------------------------------------------------
    */

    checkIn.addEventListener(
        "change",
        function() {

            updateCheckoutMinimum();

            updateSummary();
        }
    );

    checkOut.addEventListener(
        "change",
        updateSummary
    );

    adults.addEventListener(
        "change",
        updateSummary
    );

    children.addEventListener(
        "change",
        updateSummary
    );


    /*
    |--------------------------------------------------------------------------
    | FORM VALIDATION
    |--------------------------------------------------------------------------
    */

    bookingForm.addEventListener(
        "submit",
        function(event) {

            const nights =
                calculateNights();

            if (nights <= 0) {

                event.preventDefault();

                alert(
                    "Please select a valid check-in and check-out date."
                );

                return;
            }


            const option =
                roomSelect.options[
                    roomSelect.selectedIndex
                ];

            if (
                !option ||
                !option.value
            ) {

                event.preventDefault();

                alert(
                    "Please select a room."
                );

                return;
            }


            const capacity =
                parseInt(
                    option.dataset.capacity || "0"
                );

            const totalGuests =
                parseInt(
                    adults.value || "1"
                ) +
                parseInt(
                    children.value || "0"
                );


            if (
                capacity > 0 &&
                totalGuests > capacity
            ) {

                event.preventDefault();

                alert(
                    "This room can accommodate only " +
                    capacity +
                    " guest(s)."
                );

                return;
            }


            /*
            |--------------------------------------------------------------------------
            | Prevent double submit
            |--------------------------------------------------------------------------
            */

            submitButton.disabled =
                true;

            submitButton.innerHTML =
                '<i class="fa-solid fa-spinner fa-spin"></i> Creating reservation...';
        }
    );


    /*
    |--------------------------------------------------------------------------
    | INITIALIZE
    |--------------------------------------------------------------------------
    */

    updateCheckoutMinimum();

    updateSummary();
    </script>

</body>

</html>