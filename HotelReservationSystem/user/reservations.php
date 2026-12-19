<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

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
    session_destroy();
    header("Location: ../auth/login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| HELPERS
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

function statusClass(string $status): string
{
    return match (strtolower($status)) {
        "confirmed"   => "confirmed",
        "checked_in"  => "checked-in",
        "checked_out" => "checked-out",
        "cancelled"   => "cancelled",
        default       => "pending"
    };
}

function statusIcon(string $status): string
{
    return match (strtolower($status)) {
        "confirmed"   => "fa-circle-check",
        "checked_in"  => "fa-person-walking-luggage",
        "checked_out" => "fa-door-open",
        "cancelled"   => "fa-circle-xmark",
        default       => "fa-clock"
    };
}

function statusText(string $status): string
{
    return ucfirst(
        str_replace(
            "_",
            " ",
            strtolower($status)
        )
    );
}

function paymentClass(string $status): string
{
    return strtolower($status) === "paid"
        ? "paid"
        : "unpaid";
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

$message = "";
$messageType = "";

/*
|--------------------------------------------------------------------------
| CANCEL RESERVATION
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $action = trim(
        (string)($_POST["action"] ?? "")
    );

    $reservationId = (int)(
        $_POST["reservation_id"] ?? 0
    );

    $submittedToken = (string)(
        $_POST["csrf_token"] ?? ""
    );

    if (!hash_equals(
        $csrfToken,
        $submittedToken
    )) {

        $message = "Invalid security token.";
        $messageType = "error";

    } elseif (
        $action === "cancel"
        && $reservationId > 0
    ) {

        try {

            $stmt = $pdo->prepare("
                SELECT
                    id,
                    status,
                    payment_status,
                    check_in,
                    check_out
                FROM reservations
                WHERE id = ?
                  AND user_id = ?
                LIMIT 1
            ");

            $stmt->execute([
                $reservationId,
                $userId
            ]);

            $reservation =
                $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$reservation) {

                $message = "Reservation not found.";
                $messageType = "error";

            } else {

                $currentStatus = strtolower(
                    (string)$reservation["status"]
                );

                if (in_array(
                    $currentStatus,
                    [
                        "cancelled",
                        "checked_in",
                        "checked_out"
                    ],
                    true
                )) {

                    $message =
                        "This reservation cannot be cancelled.";

                    $messageType = "error";

                } else {

                    $today = date("Y-m-d");

                    if (
                        !empty($reservation["check_in"])
                        &&
                        $reservation["check_in"] < $today
                    ) {

                        $message =
                            "This reservation can no longer be cancelled.";

                        $messageType = "error";

                    } else {

                        $pdo->beginTransaction();

                        $stmt = $pdo->prepare("
                            UPDATE reservations
                            SET
                                status = 'cancelled',
                                payment_status = CASE
                                    WHEN payment_status = 'paid' THEN 'paid'
                                    ELSE 'cancelled'
                                END
                            WHERE id = ?
                              AND user_id = ?
                              AND status NOT IN (
                                  'cancelled',
                                  'checked_in',
                                  'checked_out'
                              )
                        ");

                        $stmt->execute([
                            $reservationId,
                            $userId
                        ]);

                        $pdo->prepare("
                            UPDATE payments
                            SET status = 'cancelled'
                            WHERE reservation_id = ?
                              AND status = 'pending'
                        ")->execute([$reservationId]);

                        $pdo->commit();

                        if ($stmt->rowCount() > 0) {

                            $message =
                                "Reservation cancelled successfully.";

                            $messageType = "success";

                        } else {

                            $message =
                                "Unable to cancel reservation.";

                            $messageType = "error";
                        }
                    }
                }
            }

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

            error_log(
                "Cancel reservation: " .
                $e->getMessage()
            );

            $message =
                "Something went wrong. Please try again.";

            $messageType = "error";
        }
    }
}

/*
|--------------------------------------------------------------------------
| FILTERS
|--------------------------------------------------------------------------
*/

$search = trim(
    (string)($_GET["search"] ?? "")
);

$status = strtolower(
    trim(
        (string)($_GET["status"] ?? "")
    )
);

$dateFrom = trim(
    (string)($_GET["date_from"] ?? "")
);

$dateTo = trim(
    (string)($_GET["date_to"] ?? "")
);

/*
|--------------------------------------------------------------------------
| PAGINATION
|--------------------------------------------------------------------------
*/

$perPage = 8;

$page = max(
    1,
    (int)($_GET["page"] ?? 1)
);

$offset = ($page - 1) * $perPage;

/*
|--------------------------------------------------------------------------
| WHERE
|--------------------------------------------------------------------------
*/

$where = [
    "r.user_id = :user_id"
];

$params = [
    ":user_id" => $userId
];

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
            OR rm.room_number LIKE :search
            OR rm.room_type LIKE :search
        )
    ";

    $params[":search"] =
        "%" . $search . "%";
}

/*
|--------------------------------------------------------------------------
| STATUS FILTER
|--------------------------------------------------------------------------
*/

$allowedStatuses = [
    "pending",
    "confirmed",
    "checked_in",
    "checked_out",
    "cancelled"
];

if (
    $status !== ""
    &&
    in_array(
        $status,
        $allowedStatuses,
        true
    )
) {

    $where[] = "r.status = :status";

    $params[":status"] = $status;
}

/*
|--------------------------------------------------------------------------
| DATE FILTER
|--------------------------------------------------------------------------
*/

if ($dateFrom !== "") {

    $where[] =
        "r.check_in >= :date_from";

    $params[":date_from"] = $dateFrom;
}

if ($dateTo !== "") {

    $where[] =
        "r.check_out <= :date_to";

    $params[":date_to"] = $dateTo;
}

$whereSQL = implode(
    " AND ",
    $where
);

/*
|--------------------------------------------------------------------------
| COUNT
|--------------------------------------------------------------------------
*/

$totalRows = 0;

try {

    $countSql = "
        SELECT COUNT(*)
        FROM reservations r

        INNER JOIN rooms rm
            ON rm.id = r.room_id

        INNER JOIN hotels h
            ON h.id = rm.hotel_id

        WHERE $whereSQL
    ";

    $stmt = $pdo->prepare($countSql);

    $stmt->execute($params);

    $totalRows =
        (int)$stmt->fetchColumn();

} catch (PDOException $e) {

    error_log(
        "Reservation count: " .
        $e->getMessage()
    );
}

$totalPages = max(
    1,
    (int)ceil(
        $totalRows / $perPage
    )
);

if ($page > $totalPages) {
    $page = $totalPages;
}

$offset =
    ($page - 1) * $perPage;

/*
|--------------------------------------------------------------------------
| GET RESERVATIONS
|--------------------------------------------------------------------------
*/

$reservations = [];

try {

    $sql = "
        SELECT

            r.id,
            r.user_id,
            r.room_id,

            r.check_in,
            r.check_out,

            r.adults,
            r.children,

            r.status,
            r.total_amount,

            r.notes,
            r.created_at,

            r.payment_status,
            r.payment_method,
            r.transaction_id,
            r.paid_at,

            h.id AS hotel_id,
            h.name AS hotel_name,
            h.city AS hotel_city,
            h.address AS hotel_address,
            h.phone AS hotel_phone,
            h.image AS hotel_image,

            rm.room_number,
            rm.room_type,
            rm.price AS room_price,
            rm.capacity AS room_capacity,
            rm.status AS room_status

        FROM reservations r

        INNER JOIN rooms rm
            ON rm.id = r.room_id

        INNER JOIN hotels h
            ON h.id = rm.hotel_id

        WHERE $whereSQL

        ORDER BY r.created_at DESC

        LIMIT :limit
        OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {

        $stmt->bindValue(
            $key,
            $value
        );
    }

    $stmt->bindValue(
        ":limit",
        $perPage,
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        ":offset",
        $offset,
        PDO::PARAM_INT
    );

    $stmt->execute();

    $reservations =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (PDOException $e) {

    error_log(
        "Reservations query: " .
        $e->getMessage()
    );
}

/*
|--------------------------------------------------------------------------
| SUMMARY
|--------------------------------------------------------------------------
*/

$summary = [
    "all"          => 0,
    "pending"      => 0,
    "confirmed"    => 0,
    "checked_in"   => 0,
    "checked_out"  => 0,
    "cancelled"    => 0
];

try {

    $stmt = $pdo->prepare("
        SELECT
            status,
            COUNT(*) AS total
        FROM reservations
        WHERE user_id = ?
        GROUP BY status
    ");

    $stmt->execute([
        $userId
    ]);

    $rows = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    foreach ($rows as $row) {

        $rowStatus = strtolower(
            (string)$row["status"]
        );

        if (isset(
            $summary[$rowStatus]
        )) {

            $summary[$rowStatus] =
                (int)$row["total"];
        }
    }

    $summary["all"] =
        $summary["pending"]
        + $summary["confirmed"]
        + $summary["checked_in"]
        + $summary["checked_out"]
        + $summary["cancelled"];

} catch (PDOException $e) {

    error_log(
        "Reservation summary: " .
        $e->getMessage()
    );
}

/*
|--------------------------------------------------------------------------
| USER
|--------------------------------------------------------------------------
*/

$userName =
    $user["name"]
    ??
    $user["email"]
    ??
    "User";

$userInitial = strtoupper(
    substr(
        (string)$userName,
        0,
        1
    )
);

/*
|--------------------------------------------------------------------------
| HOTEL IMAGES
|--------------------------------------------------------------------------
*/

$hotelImages = [

    "https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=1000&q=85",

    "https://images.unsplash.com/photo-1551882547-ff40c63fe5fa?auto=format&fit=crop&w=1000&q=85",

    "https://images.unsplash.com/photo-1542314831-068cd1dbfeeb?auto=format&fit=crop&w=1000&q=85",

    "https://images.unsplash.com/photo-1564501049412-61c2a3083791?auto=format&fit=crop&w=1000&q=85",

    "https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?auto=format&fit=crop&w=1000&q=85",

    "https://images.unsplash.com/photo-1578683010236-d716f9a3f461?auto=format&fit=crop&w=1000&q=85"
];

/*
|--------------------------------------------------------------------------
| PAGINATION URL
|--------------------------------------------------------------------------
*/

function pageUrl(
    int $page,
    array $extra = []
): string {

    $query = array_merge(
        $_GET,
        $extra,
        [
            "page" => $page
        ]
    );

    return "?" .
        http_build_query($query);
}

?>
<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Reservations - We Booking</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">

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
        --orange: #f59e0b;
        --red: #ef4444;
        --radius: 20px;
        --shadow: 0 10px 35px rgba(15, 23, 42, .07);
    }

    * {
        box-sizing: border-box;
        margin: 0;
        padding: 0;
    }

    body {
        font-family: 'Plus Jakarta Sans', sans-serif;
        background: var(--light);
        color: var(--dark);
        line-height: 1.5;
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

    .container {
        width: min(1240px, calc(100% - 40px));
        margin: auto;
    }

    /* NAVBAR */

    .navbar {
        position: sticky;
        top: 0;
        z-index: 1000;
        background: rgba(255, 255, 255, .94);
        backdrop-filter: blur(15px);
        border-bottom: 1px solid var(--border);
    }

    .nav-inner {
        min-height: 76px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
    }

    .logo {
        display: flex;
        align-items: center;
        gap: 10px;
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
        background: linear-gradient(135deg, #2563eb, #1d4ed8);
    }

    .nav-links {
        display: flex;
        align-items: center;
        gap: 26px;
    }

    .nav-links a {
        font-size: 13px;
        font-weight: 700;
        color: var(--muted);
    }

    .nav-links a:hover,
    .nav-links a.active {
        color: var(--primary);
    }

    .profile {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 5px 13px 5px 5px;
        border: 1px solid var(--border);
        border-radius: 50px;
        background: var(--surface);
    }

    .avatar {
        width: 38px;
        height: 38px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        background: var(--primary);
        font-weight: 800;
    }

    .profile-name {
        max-width: 120px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        font-size: 13px;
        font-weight: 700;
    }

    /* HEADER */

    .page-header {
        padding: 55px 0 35px;
        background: linear-gradient(135deg, #eff6ff, #f8fafc);
    }

    .header-content {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 30px;
    }

    .header-title h1 {
        font-size: clamp(30px, 4vw, 44px);
        line-height: 1.15;
        font-weight: 800;
        letter-spacing: -1px;
    }

    .header-title p {
        margin-top: 10px;
        color: var(--muted);
        font-size: 14px;
    }

    .header-icon {
        width: 80px;
        height: 80px;
        border-radius: 24px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--primary);
        background: var(--surface);
        box-shadow: var(--shadow);
        font-size: 32px;
    }

    /* MESSAGE */

    .message {
        margin-top: 25px;
        padding: 15px 18px;
        border-radius: 14px;
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 13px;
        font-weight: 700;
    }

    .message.success {
        color: #166534;
        background: #dcfce7;
        border: 1px solid #bbf7d0;
    }

    .message.error {
        color: #991b1b;
        background: #fee2e2;
        border: 1px solid #fecaca;
    }

    /* SUMMARY */

    .summary {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        gap: 14px;
        margin: 30px 0;
    }

    .summary-card {
        background: var(--surface);
        border-radius: 18px;
        padding: 18px;
        box-shadow: var(--shadow);
        border: 1px solid transparent;
        transition: .2s;
    }

    .summary-card:hover {
        transform: translateY(-2px);
        border-color: #dbeafe;
    }

    .summary-icon {
        width: 42px;
        height: 42px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: var(--surface-3);
        color: var(--primary);
    }

    .summary-number {
        margin-top: 12px;
        font-size: 25px;
        font-weight: 800;
    }

    .summary-label {
        color: var(--muted);
        font-size: 11px;
        font-weight: 600;
    }

    /* FILTER */

    .filter-card {
        background: var(--surface);
        padding: 20px;
        border-radius: 20px;
        box-shadow: var(--shadow);
        margin-bottom: 25px;
    }

    .filter-form {
        display: grid;
        grid-template-columns: 1.7fr 1fr 1fr 1fr auto;
        gap: 10px;
        align-items: end;
    }

    .form-group label {
        display: block;
        margin-bottom: 6px;
        font-size: 10px;
        color: var(--muted);
        font-weight: 800;
        text-transform: uppercase;
    }

    .form-control {
        width: 100%;
        height: 46px;
        border: 1px solid var(--border);
        border-radius: 12px;
        padding: 0 13px;
        outline: none;
        background: var(--surface-2);
        color: var(--dark);
        font-size: 12px;
        font-weight: 600;
    }

    .form-control:focus {
        border-color: var(--primary);
        background: var(--surface);
        box-shadow: 0 0 0 3px rgba(37, 99, 235, .08);
    }

    .filter-buttons {
        display: flex;
        gap: 8px;
    }

    .btn {
        min-height: 46px;
        padding: 0 18px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        border: none;
        border-radius: 12px;
        cursor: pointer;
        font-size: 12px;
        font-weight: 800;
        transition: .2s;
    }

    .btn-primary {
        background: var(--primary);
        color: white;
    }

    .btn-primary:hover {
        background: var(--primary-dark);
    }

    .btn-light {
        background: var(--surface-2);
        color: var(--dark);
    }

    .btn-light:hover {
        background: #e2e8f0;
    }

    /* RESULT */

    .result-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin: 30px 0 15px;
    }

    .result-header h2 {
        font-size: 22px;
        font-weight: 800;
    }

    .result-count {
        color: var(--muted);
        font-size: 12px;
    }

    /* CARD */

    .reservation-list {
        display: grid;
        gap: 16px;
    }

    .reservation-card {
        background: var(--surface);
        border-radius: 20px;
        box-shadow: var(--shadow);
        overflow: hidden;
        transition: .25s;
    }

    .reservation-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 16px 40px rgba(15, 23, 42, .10);
    }

    .reservation-main {
        display: grid;
        grid-template-columns: 250px 1fr;
        min-height: 220px;
    }

    .reservation-image {
        position: relative;
        min-height: 220px;
        overflow: hidden;
    }

    .reservation-image img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
        transition: .4s;
    }

    .reservation-card:hover .reservation-image img {
        transform: scale(1.04);
    }

    .reservation-number {
        position: absolute;
        top: 12px;
        left: 12px;
        padding: 6px 10px;
        border-radius: 50px;
        background: rgba(15, 23, 42, .75);
        color: white;
        font-size: 10px;
        font-weight: 800;
    }

    .reservation-body {
        padding: 20px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        min-width: 0;
    }

    .reservation-title {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 15px;
    }

    .reservation-title h3 {
        font-size: 18px;
        font-weight: 800;
    }

    .room-name {
        margin-top: 3px;
        color: var(--muted);
        font-size: 11px;
        font-weight: 600;
    }

    /* STATUS */

    .status {
        flex-shrink: 0;
        padding: 7px 11px;
        border-radius: 50px;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 9px;
        font-weight: 800;
        text-transform: uppercase;
    }

    .status.pending {
        background: #fef3c7;
        color: #a16207;
    }

    .status.confirmed {
        background: #dcfce7;
        color: #15803d;
    }

    .status.checked-in {
        background: #dbeafe;
        color: #1d4ed8;
    }

    .status.checked-out {
        background: #e0e7ff;
        color: #4338ca;
    }

    .status.cancelled {
        background: #fee2e2;
        color: #b91c1c;
    }

    /* DETAILS */

    .details-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 12px;
        margin: 18px 0;
    }

    .detail {
        padding: 11px;
        border-radius: 12px;
        background: var(--surface-2);
        min-width: 0;
    }

    .detail-label {
        display: block;
        color: var(--muted);
        font-size: 9px;
        font-weight: 700;
        margin-bottom: 3px;
    }

    .detail-value {
        font-size: 11px;
        font-weight: 800;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    /* PAYMENT */

    .payment-info {
        display: flex;
        align-items: center;
        gap: 7px;
        margin-top: 10px;
        font-size: 10px;
        font-weight: 800;
    }

    .payment-info.paid {
        color: #15803d;
    }

    .payment-info.unpaid {
        color: #b45309;
    }

    /* FOOTER */

    .reservation-footer {
        padding-top: 15px;
        border-top: 1px solid var(--border);
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 15px;
    }

    .amount {
        color: var(--primary);
        font-size: 20px;
        font-weight: 800;
    }

    .amount small {
        color: var(--muted);
        font-size: 9px;
        font-weight: 500;
    }

    .actions {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }

    .action-btn {
        min-height: 38px;
        padding: 0 13px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        border-radius: 10px;
        border: none;
        font-size: 10px;
        font-weight: 800;
        cursor: pointer;
    }

    .action-view {
        color: var(--primary);
        background: var(--surface-3);
    }

    .action-pay {
        color: #166534;
        background: #dcfce7;
    }

    .action-paid {
        color: #166534;
        background: #dcfce7;
        cursor: default;
    }

    .action-cancel {
        color: #b91c1c;
        background: #fee2e2;
    }

    /* EMPTY */

    .empty {
        background: var(--surface);
        border-radius: 20px;
        padding: 65px 25px;
        text-align: center;
        box-shadow: var(--shadow);
    }

    .empty-icon {
        width: 75px;
        height: 75px;
        margin: 0 auto 15px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 22px;
        color: #94a3b8;
        background: var(--surface-2);
        font-size: 30px;
    }

    .empty h3 {
        font-size: 18px;
    }

    .empty p {
        margin: 6px auto 20px;
        max-width: 450px;
        color: var(--muted);
        font-size: 12px;
    }

    /* PAGINATION */

    .pagination {
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 6px;
        margin: 30px 0 60px;
        flex-wrap: wrap;
    }

    .pagination a {
        min-width: 38px;
        height: 38px;
        padding: 0 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 10px;
        background: var(--surface);
        color: var(--dark);
        border: 1px solid var(--border);
        font-size: 11px;
        font-weight: 800;
    }

    .pagination a:hover,
    .pagination a.active {
        background: var(--primary);
        color: white;
        border-color: var(--primary);
    }

    .pagination a.disabled {
        opacity: .4;
        pointer-events: none;
    }

    /* FOOTER */

    footer {
        margin-top: 70px;
        padding: 45px 0 22px;
        background: #0f172a;
        color: white;
    }

    .footer-grid {
        display: grid;
        grid-template-columns: 2fr 1fr 1fr 1fr;
        gap: 35px;
    }

    footer h3 {
        margin-bottom: 10px;
        font-size: 18px;
    }

    footer h4 {
        margin-bottom: 13px;
        font-size: 12px;
    }

    footer p,
    footer li {
        color: #94a3b8;
        font-size: 11px;
    }

    footer ul {
        list-style: none;
    }

    footer li {
        margin-bottom: 8px;
    }

    .footer-bottom {
        margin-top: 30px;
        padding-top: 18px;
        border-top: 1px solid rgba(255, 255, 255, .1);
        text-align: center;
        color: #64748b;
        font-size: 10px;
    }

    /* RESPONSIVE */

    @media(max-width:1100px) {

        .summary {
            grid-template-columns: repeat(3, 1fr);
        }

        .filter-form {
            grid-template-columns: repeat(2, 1fr);
        }

        .filter-buttons {
            grid-column: 1/-1;
        }

        .reservation-main {
            grid-template-columns: 200px 1fr;
        }

        .details-grid {
            grid-template-columns: repeat(2, 1fr);
        }

        .footer-grid {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media(max-width:800px) {

        .nav-links {
            display: none;
        }

        .profile-name {
            display: none;
        }

        .summary {
            grid-template-columns: repeat(2, 1fr);
        }

        .reservation-main {
            grid-template-columns: 1fr;
        }

        .reservation-image {
            height: 200px;
            min-height: 200px;
        }
    }

    @media(max-width:600px) {

        .container {
            width: calc(100% - 24px);
        }

        .header-icon {
            display: none;
        }

        .summary {
            grid-template-columns: 1fr 1fr;
        }

        .filter-form {
            grid-template-columns: 1fr;
        }

        .filter-buttons {
            grid-column: auto;
            display: grid;
            grid-template-columns: 1fr 1fr;
        }

        .result-header {
            align-items: flex-start;
            flex-direction: column;
            gap: 4px;
        }

        .reservation-body {
            padding: 16px;
        }

        .reservation-title {
            flex-direction: column;
            gap: 10px;
        }

        .reservation-footer {
            align-items: flex-start;
            flex-direction: column;
        }

        .actions {
            width: 100%;
        }

        .action-btn {
            flex: 1;
        }

        .footer-grid {
            grid-template-columns: 1fr;
        }
    }

    @media(max-width:380px) {

        .summary {
            grid-template-columns: 1fr;
        }

        .details-grid {
            grid-template-columns: 1fr;
        }

        .filter-buttons {
            grid-template-columns: 1fr;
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


    <!-- HEADER -->

    <section class="page-header">

        <div class="container header-content">

            <div class="header-title">

                <h1>
                    My Reservations
                </h1>

                <p>
                    Manage and track all your hotel reservations.
                </p>

            </div>

            <div class="header-icon">
                <i class="fa-solid fa-calendar-check"></i>
            </div>

        </div>

    </section>


    <main class="container">


        <!-- MESSAGE -->

        <?php if ($message !== ""): ?>

        <div class="message <?= e($messageType) ?>">

            <i class="fa-solid
<?= $messageType === "success"
    ? "fa-circle-check"
    : "fa-circle-exclamation"
?>">
            </i>

            <?= e($message) ?>

        </div>

        <?php endif; ?>


        <!-- SUMMARY -->

        <div class="summary">

            <div class="summary-card">

                <div class="summary-icon">
                    <i class="fa-solid fa-layer-group"></i>
                </div>

                <div class="summary-number">
                    <?= $summary["all"] ?>
                </div>

                <div class="summary-label">
                    All Reservations
                </div>

            </div>


            <div class="summary-card">

                <div class="summary-icon">
                    <i class="fa-solid fa-clock"></i>
                </div>

                <div class="summary-number">
                    <?= $summary["pending"] ?>
                </div>

                <div class="summary-label">
                    Pending
                </div>

            </div>


            <div class="summary-card">

                <div class="summary-icon">
                    <i class="fa-solid fa-circle-check"></i>
                </div>

                <div class="summary-number">
                    <?= $summary["confirmed"] ?>
                </div>

                <div class="summary-label">
                    Confirmed
                </div>

            </div>


            <div class="summary-card">

                <div class="summary-icon">
                    <i class="fa-solid fa-person-walking-luggage"></i>
                </div>

                <div class="summary-number">
                    <?= $summary["checked_in"] ?>
                </div>

                <div class="summary-label">
                    Checked In
                </div>

            </div>


            <div class="summary-card">

                <div class="summary-icon">
                    <i class="fa-solid fa-circle-xmark"></i>
                </div>

                <div class="summary-number">
                    <?= $summary["cancelled"] ?>
                </div>

                <div class="summary-label">
                    Cancelled
                </div>

            </div>

        </div>


        <!-- FILTER -->

        <section class="filter-card">

            <form method="GET" class="filter-form">

                <div class="form-group">

                    <label>
                        Search
                    </label>

                    <input type="text" name="search" class="form-control" value="<?= e($search) ?>"
                        placeholder="Hotel, city, room...">

                </div>


                <div class="form-group">

                    <label>
                        Status
                    </label>

                    <select name="status" class="form-control">

                        <option value="">
                            All Status
                        </option>

                        <?php foreach (
    $allowedStatuses
    as $item
): ?>

                        <option value="<?= e($item) ?>" <?= $status === $item
    ? "selected"
    : "" ?>>

                            <?= e(
    statusText($item)
) ?>

                        </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div class="form-group">

                    <label>
                        From
                    </label>

                    <input type="date" name="date_from" class="form-control" value="<?= e($dateFrom) ?>">

                </div>


                <div class="form-group">

                    <label>
                        To
                    </label>

                    <input type="date" name="date_to" class="form-control" value="<?= e($dateTo) ?>">

                </div>


                <div class="filter-buttons">

                    <button type="submit" class="btn btn-primary">

                        <i class="fa-solid fa-filter"></i>

                        Filter

                    </button>

                    <a href="reservations.php" class="btn btn-light">

                        <i class="fa-solid fa-rotate-left"></i>

                        Reset

                    </a>

                </div>

            </form>

        </section>


        <!-- RESULT -->

        <div class="result-header">

            <h2>
                Reservations
            </h2>

            <span class="result-count">

                Showing
                <?= count($reservations) ?>
                of
                <?= $totalRows ?>

            </span>

        </div>


        <!-- RESERVATIONS -->

        <?php if (empty($reservations)): ?>

        <div class="empty">

            <div class="empty-icon">

                <i class="fa-solid fa-calendar-xmark"></i>

            </div>

            <h3>
                No reservations found
            </h3>

            <p>
                You don't have any reservations matching
                the selected filters.
            </p>

            <a href="hotels.php" class="btn btn-primary">

                <i class="fa-solid fa-hotel"></i>

                Explore Hotels

            </a>

        </div>

        <?php else: ?>

        <div class="reservation-list">

            <?php foreach (
    $reservations
    as $index => $reservation
): ?>

            <?php

$statusValue = strtolower(
    (string)(
        $reservation["status"]
        ?? "pending"
    )
);

$paymentStatus = strtolower(
    (string)(
        $reservation["payment_status"]
        ?? "unpaid"
    )
);

$hotelImage = hotelImageUrl($reservation["hotel_image"] ?? null);

$amount = (float)(
    $reservation["total_amount"]
    ?? 0
);

$canPay =
    in_array(
        $statusValue,
        [
            "pending",
            "confirmed"
        ],
        true
    )
    &&
    $paymentStatus !== "paid"
    &&
    $amount > 0;

$canCancel =
    !in_array(
        $statusValue,
        [
            "cancelled",
            "checked_in",
            "checked_out"
        ],
        true
    );

?>

            <article class="reservation-card">

                <div class="reservation-main">


                    <!-- IMAGE -->

                    <div class="reservation-image">

                        <img src="<?= e($hotelImage) ?>" alt="<?= e(
    $reservation["hotel_name"]
    ?? "Hotel"
) ?>" loading="lazy">

                        <span class="reservation-number">

                            #<?= (int)$reservation["id"] ?>

                        </span>

                    </div>


                    <!-- BODY -->

                    <div class="reservation-body">

                        <div>

                            <div class="reservation-title">

                                <div>

                                    <h3>

                                        <?= e(
    $reservation["hotel_name"]
    ?: "Hotel"
) ?>

                                    </h3>

                                    <div class="room-name">

                                        <i class="fa-solid fa-bed"></i>

                                        Room
                                        <?= e(
    $reservation["room_number"]
    ?: "-"
) ?>

                                        •

                                        <?= e(
    $reservation["room_type"]
    ?: "Standard"
) ?>

                                    </div>

                                </div>


                                <span class="status
<?= e(
    statusClass($statusValue)
) ?>">

                                    <i class="fa-solid
<?= e(
    statusIcon($statusValue)
) ?>">
                                    </i>

                                    <?= e(
    statusText($statusValue)
) ?>

                                </span>

                            </div>


                            <!-- DETAILS -->

                            <div class="details-grid">

                                <div class="detail">

                                    <span class="detail-label">
                                        Check-in
                                    </span>

                                    <span class="detail-value">

                                        <?= e(
    $reservation["check_in"]
    ?: "-"
) ?>

                                    </span>

                                </div>


                                <div class="detail">

                                    <span class="detail-label">
                                        Check-out
                                    </span>

                                    <span class="detail-value">

                                        <?= e(
    $reservation["check_out"]
    ?: "-"
) ?>

                                    </span>

                                </div>


                                <div class="detail">

                                    <span class="detail-label">
                                        Guests
                                    </span>

                                    <span class="detail-value">

                                        <?= (int)(
    $reservation["adults"]
    ?? 0
) ?>

                                        Adults

                                        <?php if (
    (int)(
        $reservation["children"]
        ?? 0
    ) > 0
): ?>

                                        •

                                        <?= (int)(
    $reservation["children"]
    ?? 0
) ?>

                                        Children

                                        <?php endif; ?>

                                    </span>

                                </div>


                                <div class="detail">

                                    <span class="detail-label">
                                        Location
                                    </span>

                                    <span class="detail-value">

                                        <?= e(
    $reservation["hotel_city"]
    ?: $reservation["hotel_address"]
    ?: "-"
) ?>

                                    </span>

                                </div>

                            </div>


                            <!-- PAYMENT STATUS -->

                            <?php if (
    $paymentStatus === "paid"
): ?>

                            <div class="payment-info paid">

                                <i class="fa-solid fa-circle-check"></i>

                                Paid

                                <?php if (
    !empty(
        $reservation["payment_method"]
    )
): ?>

                                •

                                <?= e(
    strtoupper(
        (string)$reservation["payment_method"]
    )
) ?>

                                <?php endif; ?>

                                <?php if (
    !empty(
        $reservation["paid_at"]
    )
): ?>

                                •

                                <?= e(
    (string)$reservation["paid_at"]
) ?>

                                <?php endif; ?>

                            </div>

                            <?php else: ?>

                            <div class="payment-info unpaid">

                                <i class="fa-solid fa-clock"></i>

                                Payment Unpaid

                            </div>

                            <?php endif; ?>

                        </div>


                        <!-- FOOTER -->

                        <div class="reservation-footer">

                            <div class="amount">

                                $<?= number_format(
    $amount,
    2
) ?>

                                <small>
                                    total
                                </small>

                            </div>


                            <div class="actions">


                                <!-- VIEW -->

                                <a href="booking.php?reservation_id=<?= (int)$reservation["id"] ?>"
                                    class="action-btn action-view">

                                    <i class="fa-solid fa-eye"></i>

                                    View

                                </a>


                                <!-- PAY -->

                                <?php if ($canPay): ?>

                                <a href="../payment/create.php?reservation_id=<?= (int)$reservation["id"] ?>"
                                    class="action-btn action-pay">

                                    <i class="fa-solid fa-credit-card"></i>

                                    Pay Now

                                </a>

                                <?php elseif (
    $paymentStatus === "paid"
): ?>

                                <span class="action-btn action-paid">

                                    <i class="fa-solid fa-check"></i>

                                    Paid

                                </span>

                                <?php endif; ?>


                                <!-- CANCEL -->

                                <?php if ($canCancel): ?>

                                <form method="POST" class="cancel-form">

                                    <input type="hidden" name="action" value="cancel">

                                    <input type="hidden" name="reservation_id" value="<?= (int)$reservation["id"] ?>">

                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                                    <button type="submit" class="action-btn action-cancel">

                                        <i class="fa-solid fa-ban"></i>

                                        Cancel

                                    </button>

                                </form>

                                <?php endif; ?>

                            </div>

                        </div>

                    </div>

                </div>

            </article>

            <?php endforeach; ?>

        </div>

        <?php endif; ?>


        <!-- PAGINATION -->

        <?php if (
    $totalPages > 1
): ?>

        <div class="pagination">

            <a href="<?= e(
    pageUrl(
        max(
            1,
            $page - 1
        )
    )
) ?>" class="<?= $page <= 1
    ? "disabled"
    : "" ?>">

                <i class="fa-solid fa-chevron-left"></i>

            </a>


            <?php

$startPage = max(
    1,
    $page - 2
);

$endPage = min(
    $totalPages,
    $page + 2
);

?>

            <?php for (
    $i = $startPage;
    $i <= $endPage;
    $i++
): ?>

            <a href="<?= e(
    pageUrl($i)
) ?>" class="<?= $i === $page
    ? "active"
    : "" ?>">

                <?= $i ?>

            </a>

            <?php endfor; ?>


            <a href="<?= e(
    pageUrl(
        min(
            $totalPages,
            $page + 1
        )
    )
) ?>" class="<?= $page >= $totalPages
    ? "disabled"
    : "" ?>">

                <i class="fa-solid fa-chevron-right"></i>

            </a>

        </div>

        <?php endif; ?>

    </main>


    <!-- FOOTER -->

    <footer>

        <div class="container">

            <div class="footer-grid">

                <div>

                    <h3>
                        We Booking
                    </h3>

                    <p>
                        Explore More. Worry Less.
                        Book hotels, rooms and unforgettable
                        travel experiences easily.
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
| CANCEL CONFIRMATION
|--------------------------------------------------------------------------
*/

    document
        .querySelectorAll(".cancel-form")
        .forEach(function(form) {

            form.addEventListener(
                "submit",
                function(event) {

                    const confirmed =
                        confirm(
                            "Are you sure you want to cancel this reservation?"
                        );

                    if (!confirmed) {
                        event.preventDefault();
                    }

                }
            );

        });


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

                const from =
                    document.querySelector(
                        '[name="date_from"]'
                    ).value;

                const to =
                    document.querySelector(
                        '[name="date_to"]'
                    ).value;

                if (
                    from &&
                    to &&
                    to < from
                ) {

                    event.preventDefault();

                    alert(
                        "The To date must be after or equal to the From date."
                    );

                }

            }
        );

    }


    /*
    |--------------------------------------------------------------------------
    | AUTO HIDE MESSAGE
    |--------------------------------------------------------------------------
    */

    const message =
        document.querySelector(
            ".message"
        );

    if (message) {

        setTimeout(
            function() {

                message.style.transition =
                    "opacity .4s";

                message.style.opacity = "0";

            },
            5000
        );

    }
    </script>

    <script src="../assets/js/live-refresh.js"></script>

</body>

</html>
