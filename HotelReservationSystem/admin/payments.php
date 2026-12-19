<?php
declare(strict_types=1);

session_start();

require_once "../config/database.php";

/*
|--------------------------------------------------------------------------
| ADMIN AUTHENTICATION
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION["user"]) ||
    strtolower(
        trim(
            (string)($_SESSION["user"]["role"] ?? "")
        )
    ) !== "admin"
) {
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

/*
|--------------------------------------------------------------------------
| CSRF TOKEN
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
| SEARCH + FILTER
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

$allowedStatuses = [
    "paid",
    "pending",
    "failed",
    "cancelled"
];

if (!in_array($status, $allowedStatuses, true)) {
    $status = "";
}

/*
|--------------------------------------------------------------------------
| DELETE PAYMENT
|--------------------------------------------------------------------------
| IMPORTANT:
| Delete uses POST + CSRF instead of GET.
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $action = $_POST["action"] ?? "";

    if ($action === "delete_payment") {

        $postedToken =
            (string)($_POST["csrf_token"] ?? "");

        if (
            !hash_equals(
                $csrfToken,
                $postedToken
            )
        ) {

            $_SESSION["error"] =
                "Invalid security token.";

            header("Location: payments.php");
            exit;
        }

        $id = filter_var(
            $_POST["id"] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$id || $id <= 0) {

            $_SESSION["error"] =
                "Invalid payment ID.";

            header("Location: payments.php");
            exit;
        }

        try {

            /*
            |----------------------------------------------------------
            | Check payment
            |----------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                SELECT
                    id,
                    status
                FROM payments
                WHERE id = ?
                LIMIT 1
            ");

            $stmt->execute([$id]);

            $payment =
                $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$payment) {

                $_SESSION["error"] =
                    "Payment not found.";

            } elseif (
                strtolower(
                    trim(
                        (string)$payment["status"]
                    )
                ) === "paid"
            ) {

                $_SESSION["error"] =
                    "Paid payments cannot be deleted.";

            } else {

                /*
                |------------------------------------------------------
                | Delete
                |------------------------------------------------------
                */

                $delete = $pdo->prepare("
                    DELETE FROM payments
                    WHERE id = ?
                    LIMIT 1
                ");

                $delete->execute([$id]);

                if ($delete->rowCount() > 0) {

                    $_SESSION["success"] =
                        "Payment deleted successfully.";

                } else {

                    $_SESSION["error"] =
                        "Payment could not be deleted.";
                }
            }

        } catch (PDOException $e) {

            error_log(
                "Payment delete error: " .
                $e->getMessage()
            );

            $_SESSION["error"] =
                "Unable to delete payment.";
        }

        header("Location: payments.php");
        exit;
    }
}

/*
|--------------------------------------------------------------------------
| STATISTICS
|--------------------------------------------------------------------------
*/

$totalPayments = 0;

$paidAmount = 0;
$pendingAmount = 0;
$failedAmount = 0;

$paidCount = 0;
$pendingCount = 0;
$failedCount = 0;

try {

    /*
    |----------------------------------------------------------
    | Total
    |----------------------------------------------------------
    */

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM payments
    ");

    $totalPayments =
        (int)$stmt->fetchColumn();


    /*
    |----------------------------------------------------------
    | Paid
    |----------------------------------------------------------
    */

    $stmt = $pdo->query("
        SELECT
            COALESCE(SUM(amount), 0)
        FROM payments
        WHERE status = 'paid'
    ");

    $paidAmount =
        (float)$stmt->fetchColumn();


    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM payments
        WHERE status = 'paid'
    ");

    $paidCount =
        (int)$stmt->fetchColumn();


    /*
    |----------------------------------------------------------
    | Pending
    |----------------------------------------------------------
    */

    $stmt = $pdo->query("
        SELECT
            COALESCE(SUM(amount), 0)
        FROM payments
        WHERE status = 'pending'
    ");

    $pendingAmount =
        (float)$stmt->fetchColumn();


    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM payments
        WHERE status = 'pending'
    ");

    $pendingCount =
        (int)$stmt->fetchColumn();


    /*
    |----------------------------------------------------------
    | Failed + Cancelled
    |----------------------------------------------------------
    */

    $stmt = $pdo->query("
        SELECT
            COALESCE(SUM(amount), 0)
        FROM payments
        WHERE status IN (
            'failed',
            'cancelled'
        )
    ");

    $failedAmount =
        (float)$stmt->fetchColumn();


    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM payments
        WHERE status IN (
            'failed',
            'cancelled'
        )
    ");

    $failedCount =
        (int)$stmt->fetchColumn();

} catch (PDOException $e) {

    error_log(
        "Payment statistics error: " .
        $e->getMessage()
    );
}

/*
|--------------------------------------------------------------------------
| PAYMENT QUERY
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        p.id,
        p.reservation_id,
        p.amount,
        p.payment_method,
        p.status,
        p.paid_at,
        p.created_at
    FROM payments p
";

$where = [];
$params = [];

/*
|--------------------------------------------------------------------------
| SEARCH
|--------------------------------------------------------------------------
*/

if ($search !== "") {

    $where[] = "
        (
            CAST(p.id AS CHAR)
                LIKE :search

            OR CAST(p.reservation_id AS CHAR)
                LIKE :search

            OR p.payment_method
                LIKE :search

            OR p.status
                LIKE :search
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

if ($status !== "") {

    /*
    | Failed filter includes cancelled.
    */

    if ($status === "failed") {

        $where[] = "
            p.status IN (
                'failed',
                'cancelled'
            )
        ";

    } else {

        $where[] = "
            p.status = :status
        ";

        $params[":status"] =
            $status;
    }
}

/*
|--------------------------------------------------------------------------
| WHERE
|--------------------------------------------------------------------------
*/

if (!empty($where)) {

    $sql .= "
        WHERE
        " .
        implode(
            " AND ",
            $where
        );
}

/*
|--------------------------------------------------------------------------
| ORDER
|--------------------------------------------------------------------------
*/

$sql .= "
    ORDER BY p.id DESC
";

/*
|--------------------------------------------------------------------------
| FETCH PAYMENTS
|--------------------------------------------------------------------------
*/

$payments = [];

try {

    $stmt =
        $pdo->prepare($sql);

    $stmt->execute($params);

    $payments =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (PDOException $e) {

    error_log(
        "Payment fetch error: " .
        $e->getMessage()
    );

    $_SESSION["error"] =
        "Unable to load payments.";
}

/*
|--------------------------------------------------------------------------
| USER INFORMATION
|--------------------------------------------------------------------------
*/

$userName =
    (string)(
        $_SESSION["user"]["name"]
        ?? "Admin"
    );

$userRole =
    ucfirst(
        strtolower(
            (string)(
                $_SESSION["user"]["role"]
                ?? "admin"
            )
        )
    );

$avatar =
    strtoupper(
        substr(
            $userName,
            0,
            1
        )
    );

?>
<?php ob_start(); ?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        Payments - We Booking
    </title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
    * {
        box-sizing: border-box;
    }

    body {
        margin: 0;
        background: #f5f7fb;
    }

    /* =====================================================
           MAIN
        ===================================================== */

    .payment-page {
        padding: 30px;
        max-width: 1600px;
        margin: auto;
    }

    /* =====================================================
           HEADER
        ===================================================== */

    .payment-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 20px;
        margin-bottom: 25px;
    }

    .payment-header h1 {
        margin: 6px 0;
        font-size: 30px;
        font-weight: 800;
        color: #0f172a;
    }

    .payment-header p {
        margin: 0;
        color: #64748b;
    }

    .label {
        font-size: 11px;
        font-weight: 800;
        letter-spacing: 1.5px;
        color: #6366f1;
    }

    .header-actions {
        display: flex;
        gap: 10px;
    }

    .back-btn,
    .add-btn {
        text-decoration: none;
        padding: 11px 17px;
        border-radius: 10px;
        font-weight: 700;
        transition: .2s;
    }

    .back-btn {
        background: white;
        color: #334155;
        border: 1px solid #e2e8f0;
    }

    .back-btn:hover {
        background: #f8fafc;
    }

    .add-btn {
        background: #4f46e5;
        color: white;
    }

    .add-btn:hover {
        background: #4338ca;
        transform: translateY(-1px);
    }

    /* =====================================================
           ALERT
        ===================================================== */

    .alert {
        padding: 14px 18px;
        border-radius: 12px;
        margin-bottom: 20px;
        font-weight: 600;
    }

    .alert.success {
        background: #dcfce7;
        color: #166534;
    }

    .alert.error {
        background: #fee2e2;
        color: #991b1b;
    }

    /* =====================================================
           STATS
        ===================================================== */

    .stats {
        display: grid;
        grid-template-columns:
            repeat(4, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 25px;
    }

    .stat {
        background: #fff;
        padding: 22px;
        border-radius: 16px;
        border: 1px solid #e5e7eb;

        display: flex;
        align-items: center;
        gap: 15px;

        box-shadow:
            0 8px 25px rgba(15, 23, 42, .05);

        transition: .2s;
    }

    .stat:hover {
        transform: translateY(-2px);
    }

    .stat-icon {
        width: 52px;
        height: 52px;
        min-width: 52px;

        border-radius: 14px;

        display: flex;
        align-items: center;
        justify-content: center;

        font-size: 23px;
    }

    .blue {
        background: #eff6ff;
    }

    .green {
        background: #ecfdf5;
    }

    .orange {
        background: #fff7ed;
    }

    .red {
        background: #fef2f2;
    }

    .stat small {
        color: #64748b;
        display: block;
        margin-bottom: 4px;
    }

    .stat strong {
        font-size: 23px;
        display: block;
        color: #0f172a;
    }

    .stat span {
        color: #94a3b8;
        font-size: 12px;
    }

    /* =====================================================
           TOOLBAR
        ===================================================== */

    .toolbar {
        background: white;
        border: 1px solid #e5e7eb;
        border-radius: 15px;
        padding: 16px;
        margin-bottom: 20px;

        display: flex;
        justify-content: space-between;
        align-items: center;

        gap: 15px;
        flex-wrap: wrap;
    }

    .search-form {
        display: flex;
        gap: 8px;

        flex: 1;
        max-width: 600px;
    }

    .search-form input {
        flex: 1;

        min-width: 0;

        border: 1px solid #dbe1ea;

        padding: 11px 14px;

        border-radius: 9px;

        outline: none;

        font-size: 14px;
    }

    .search-form input:focus {
        border-color: #6366f1;

        box-shadow:
            0 0 0 3px rgba(99, 102, 241, .10);
    }

    .search-form button {
        border: 0;

        background: #4f46e5;

        color: white;

        border-radius: 9px;

        padding: 0 18px;

        cursor: pointer;

        font-weight: 700;

        white-space: nowrap;
    }

    .filters {
        display: flex;
        gap: 7px;
        flex-wrap: wrap;
    }

    .filter {
        text-decoration: none;

        padding: 9px 14px;

        background: #f1f5f9;

        color: #475569;

        border-radius: 9px;

        font-size: 13px;

        font-weight: 600;

        transition: .2s;
    }

    .filter:hover {
        background: #e2e8f0;
    }

    .filter.active {
        background: #4f46e5;
        color: white;
    }

    /* =====================================================
           TABLE CARD
        ===================================================== */

    .table-card {
        background: white;

        border:
            1px solid #e5e7eb;

        border-radius: 16px;

        overflow: hidden;

        box-shadow:
            0 8px 25px rgba(15, 23, 42, .05);
    }

    .table-header {
        padding: 20px;

        border-bottom:
            1px solid #eef2f7;

        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .table-header h3 {
        margin: 0;
        color: #0f172a;
    }

    .table-header span {
        color: #94a3b8;
        font-size: 13px;
    }

    .table-wrapper {
        overflow-x: auto;
    }

    .payment-table {
        width: 100%;

        min-width: 1000px;

        border-collapse: collapse;
    }

    .payment-table th {
        background: #f8fafc;

        color: #64748b;

        text-transform: uppercase;

        font-size: 11px;

        letter-spacing: .7px;

        padding: 15px;

        text-align: left;

        white-space: nowrap;
    }

    .payment-table td {
        padding: 15px;

        border-top:
            1px solid #eef2f7;

        font-size: 14px;

        color: #334155;

        white-space: nowrap;
    }

    .payment-table tbody tr {
        transition: .15s;
    }

    .payment-table tbody tr:hover {
        background: #fafbff;
    }

    /* =====================================================
           IDs / AMOUNT
        ===================================================== */

    .payment-id {
        color: #4f46e5;
        font-weight: 800;
    }

    .reservation-id {
        color: #475569;
        font-weight: 700;
    }

    .amount {
        font-weight: 800;
        color: #0f172a;
    }

    .method {
        text-transform: capitalize;
        font-weight: 600;
    }

    /* =====================================================
           STATUS
        ===================================================== */

    .status {
        display: inline-flex;

        align-items: center;

        padding: 6px 11px;

        border-radius: 20px;

        font-size: 12px;

        font-weight: 700;
    }

    .status-paid {
        background: #dcfce7;
        color: #15803d;
    }

    .status-pending {
        background: #fef3c7;
        color: #b45309;
    }

    .status-failed,
    .status-cancelled {
        background: #fee2e2;
        color: #b91c1c;
    }

    /* =====================================================
           ACTIONS
        ===================================================== */

    .actions {
        display: flex;
        gap: 7px;
    }

    .action {
        width: 35px;
        height: 35px;

        display: flex;
        align-items: center;
        justify-content: center;

        border-radius: 8px;

        text-decoration: none;

        border: 0;

        cursor: pointer;

        font-size: 15px;
    }

    .edit {
        background: #eff6ff;
        color: #2563eb;
    }

    .edit:hover {
        background: #dbeafe;
    }

    .delete {
        background: #fef2f2;
        color: #dc2626;
    }

    .delete:hover {
        background: #fee2e2;
    }

    /* =====================================================
           EMPTY
        ===================================================== */

    .empty {
        padding: 70px 20px;
        text-align: center;
        color: #64748b;
    }

    .empty-icon {
        width: 70px;
        height: 70px;

        margin:
            0 auto 15px;

        border-radius: 20px;

        background: #f1f5f9;

        display: flex;
        align-items: center;
        justify-content: center;

        font-size: 32px;
    }

    .empty h3 {
        color: #334155;
        margin-bottom: 5px;
    }

    .empty p {
        margin: 0;
    }

    /* =====================================================
           RESPONSIVE
        ===================================================== */

    @media (max-width: 1100px) {

        .stats {
            grid-template-columns:
                repeat(2, 1fr);
        }

    }

    @media (max-width: 800px) {

        .payment-page {
            padding: 20px;
        }

        .payment-header {
            flex-direction: column;
            align-items: flex-start;
        }

        .header-actions {
            width: 100%;
        }

        .back-btn,
        .add-btn {
            flex: 1;
            text-align: center;
        }

        .toolbar {
            align-items: stretch;
        }

        .search-form {
            max-width: none;
            width: 100%;
        }

    }

    @media (max-width: 600px) {

        .stats {
            grid-template-columns: 1fr;
        }

        .search-form {
            flex-direction: column;
        }

        .search-form button {
            padding: 11px;
        }

        .filters {
            width: 100%;
        }

        .filter {
            flex: 1;
            text-align: center;
        }

    }
    </style>

</head>

<body>

    <div class="layout">

        <!-- =====================================================
         SIDEBAR
    ====================================================== -->

        <!-- Shared dashboard sidebar is rendered after output buffering. -->


        <!-- =====================================================
         MAIN CONTENT
    ====================================================== -->

        <main class="main-content">

            <!-- =================================================
             TOPBAR
        ================================================== -->

            <header class="topbar">

                <div class="topbar-left">

                    <button class="mobile-menu" type="button" onclick="toggleSidebar()">
                        ☰
                    </button>

                    <div>

                        <h2>
                            Payments
                        </h2>

                        <span>
                            Hotel Reservation Management System
                        </span>

                    </div>

                </div>


                <div class="topbar-right">

                    <button class="notification" type="button">
                        🔔
                    </button>


                    <div class="top-profile">

                        <div class="top-avatar">

                            <?= e($avatar) ?>

                        </div>

                        <div>

                            <strong>
                                <?= e($userName) ?>
                            </strong>

                            <small>
                                <?= e($userRole) ?>
                            </small>

                        </div>

                    </div>

                </div>

            </header>


            <!-- =================================================
             CONTENT
        ================================================== -->

            <section class="content">

                <div class="payment-page">


                    <!-- =================================================
                     HEADER
                ================================================== -->

                    <div class="payment-header">

                        <div>

                            <span class="label">
                                FINANCE MANAGEMENT
                            </span>

                            <h1>
                                Payments
                            </h1>

                            <p>
                                Manage and monitor all hotel
                                payment transactions.
                            </p>

                        </div>


                        <div class="header-actions">

                            <a href="dashboard.php" class="back-btn">
                                ← Dashboard
                            </a>

                            <a href="payment_create.php" class="add-btn">
                                + Add Payment
                            </a>

                        </div>

                    </div>


                    <!-- =================================================
                     ALERTS
                ================================================== -->

                    <?php if (!empty($_SESSION["success"])): ?>

                    <div class="alert success">

                        ✓
                        <?= e($_SESSION["success"]) ?>

                    </div>

                    <?php
                    unset($_SESSION["success"]);
                    ?>

                    <?php endif; ?>


                    <?php if (!empty($_SESSION["error"])): ?>

                    <div class="alert error">

                        ⚠
                        <?= e($_SESSION["error"]) ?>

                    </div>

                    <?php
                    unset($_SESSION["error"]);
                    ?>

                    <?php endif; ?>


                    <!-- =================================================
                     STATISTICS
                ================================================== -->

                    <div class="stats">


                        <!-- TOTAL -->

                        <div class="stat">

                            <div class="stat-icon blue">
                                💳
                            </div>

                            <div>

                                <small>
                                    Total Payments
                                </small>

                                <strong>
                                    <?= number_format(
                                    $totalPayments
                                ) ?>
                                </strong>

                                <span>
                                    All transactions
                                </span>

                            </div>

                        </div>


                        <!-- PAID -->

                        <div class="stat">

                            <div class="stat-icon green">
                                💰
                            </div>

                            <div>

                                <small>
                                    Paid Revenue
                                </small>

                                <strong>
                                    $<?= number_format(
                                    $paidAmount,
                                    2
                                ) ?>
                                </strong>

                                <span>
                                    <?= number_format(
                                    $paidCount
                                ) ?>
                                    paid payments
                                </span>

                            </div>

                        </div>


                        <!-- PENDING -->

                        <div class="stat">

                            <div class="stat-icon orange">
                                ⏳
                            </div>

                            <div>

                                <small>
                                    Pending
                                </small>

                                <strong>
                                    $<?= number_format(
                                    $pendingAmount,
                                    2
                                ) ?>
                                </strong>

                                <span>
                                    <?= number_format(
                                    $pendingCount
                                ) ?>
                                    pending payments
                                </span>

                            </div>

                        </div>


                        <!-- FAILED -->

                        <div class="stat">

                            <div class="stat-icon red">
                                ❌
                            </div>

                            <div>

                                <small>
                                    Failed / Cancelled
                                </small>

                                <strong>
                                    $<?= number_format(
                                    $failedAmount,
                                    2
                                ) ?>
                                </strong>

                                <span>
                                    <?= number_format(
                                    $failedCount
                                ) ?>
                                    transactions
                                </span>

                            </div>

                        </div>

                    </div>


                    <!-- =================================================
                     SEARCH + FILTER
                ================================================== -->

                    <div class="toolbar">

                        <form method="GET" class="search-form">

                            <input type="search" name="search"
                                placeholder="Search payment, reservation, method or status..."
                                value="<?= e($search) ?>">

                            <?php if ($status !== ""): ?>

                            <input type="hidden" name="status" value="<?= e($status) ?>">

                            <?php endif; ?>

                            <button type="submit">
                                🔍 Search
                            </button>

                        </form>


                        <div class="filters">

                            <!-- ALL -->

                            <a href="payments.php" class="filter
                            <?= $status === ""
                                ? "active"
                                : ""
                            ?>">
                                All
                            </a>


                            <!-- PAID -->

                            <a href="?status=paid<?= $search !== ""
                                ? "&search=" .
                                    urlencode($search)
                                : ""
                            ?>" class="filter
                            <?= $status === "paid"
                                ? "active"
                                : ""
                            ?>">
                                ✓ Paid
                            </a>


                            <!-- PENDING -->

                            <a href="?status=pending<?= $search !== ""
                                ? "&search=" .
                                    urlencode($search)
                                : ""
                            ?>" class="filter
                            <?= $status === "pending"
                                ? "active"
                                : ""
                            ?>">
                                ⏳ Pending
                            </a>


                            <!-- FAILED -->

                            <a href="?status=failed<?= $search !== ""
                                ? "&search=" .
                                    urlencode($search)
                                : ""
                            ?>" class="filter
                            <?= $status === "failed"
                                ? "active"
                                : ""
                            ?>">
                                ❌ Failed
                            </a>


                            <!-- CANCELLED -->

                            <a href="?status=cancelled<?= $search !== ""
                                ? "&search=" .
                                    urlencode($search)
                                : ""
                            ?>" class="filter
                            <?= $status === "cancelled"
                                ? "active"
                                : ""
                            ?>">
                                × Cancelled
                            </a>

                        </div>

                    </div>


                    <!-- =================================================
                     TABLE
                ================================================== -->

                    <div class="table-card">


                        <div class="table-header">

                            <h3>
                                Payment Transactions
                            </h3>

                            <span>
                                <?= number_format(
                                count($payments)
                            ) ?>
                                records
                            </span>

                        </div>


                        <?php if (empty($payments)): ?>

                        <div class="empty">

                            <div class="empty-icon">
                                💳
                            </div>

                            <h3>
                                No payments found
                            </h3>

                            <p>
                                No payment transactions
                                match your search.
                            </p>

                        </div>

                        <?php else: ?>


                        <div class="table-wrapper">

                            <table class="payment-table">

                                <thead>

                                    <tr>

                                        <th>
                                            Payment ID
                                        </th>

                                        <th>
                                            Reservation
                                        </th>

                                        <th>
                                            Amount
                                        </th>

                                        <th>
                                            Method
                                        </th>

                                        <th>
                                            Status
                                        </th>

                                        <th>
                                            Paid At
                                        </th>

                                        <th>
                                            Created
                                        </th>

                                        <th>
                                            Actions
                                        </th>

                                    </tr>

                                </thead>


                                <tbody>

                                    <?php foreach (
                                    $payments
                                    as $payment
                                ): ?>

                                    <?php

                                    $paymentStatus =
                                        strtolower(
                                            trim(
                                                (string)(
                                                    $payment[
                                                        "status"
                                                    ]
                                                    ?? "pending"
                                                )
                                            )
                                        );

                                    $validStatuses = [
                                        "paid",
                                        "pending",
                                        "failed",
                                        "cancelled"
                                    ];

                                    if (
                                        !in_array(
                                            $paymentStatus,
                                            $validStatuses,
                                            true
                                        )
                                    ) {
                                        $paymentStatus =
                                            "pending";
                                    }

                                    $statusClass =
                                        "status-" .
                                        $paymentStatus;

                                    $method =
                                        (string)(
                                            $payment[
                                                "payment_method"
                                            ]
                                            ?? "Unknown"
                                        );

                                    ?>


                                    <tr>


                                        <!-- ID -->

                                        <td>

                                            <span class="payment-id">

                                                #<?= (int)(
                                                    $payment["id"]
                                                    ?? 0
                                                ) ?>

                                            </span>

                                        </td>


                                        <!-- RESERVATION -->

                                        <td>

                                            <?php
                                            $reservationId =
                                                $payment[
                                                    "reservation_id"
                                                ]
                                                ?? null;
                                            ?>

                                            <?php if (
                                                !empty(
                                                    $reservationId
                                                )
                                            ): ?>

                                            <span class="reservation-id">
                                                #<?= (int)$reservationId ?>
                                            </span>

                                            <?php else: ?>

                                            —

                                            <?php endif; ?>

                                        </td>


                                        <!-- AMOUNT -->

                                        <td>

                                            <span class="amount">

                                                $<?= number_format(
                                                    (float)(
                                                        $payment[
                                                            "amount"
                                                        ]
                                                        ?? 0
                                                    ),
                                                    2
                                                ) ?>

                                            </span>

                                        </td>


                                        <!-- METHOD -->

                                        <td>

                                            <span class="method">

                                                <?= e(
                                                    ucfirst(
                                                        $method
                                                    )
                                                ) ?>

                                            </span>

                                        </td>


                                        <!-- STATUS -->

                                        <td>

                                            <span class="status
                                                <?= e(
                                                    $statusClass
                                                ) ?>">

                                                <?php

                                                if (
                                                    $paymentStatus
                                                    === "paid"
                                                ) {

                                                    echo "✓ Paid";

                                                } elseif (
                                                    $paymentStatus
                                                    === "pending"
                                                ) {

                                                    echo "⏳ Pending";

                                                } elseif (
                                                    $paymentStatus
                                                    === "cancelled"
                                                ) {

                                                    echo "× Cancelled";

                                                } else {

                                                    echo "❌ Failed";
                                                }

                                                ?>

                                            </span>

                                        </td>


                                        <!-- PAID AT -->

                                        <td>

                                            <?php if (
                                                !empty(
                                                    $payment[
                                                        "paid_at"
                                                    ]
                                                )
                                            ): ?>

                                            <?= e(
                                                    date(
                                                        "M d, Y H:i",
                                                        strtotime(
                                                            (string)(
                                                                $payment[
                                                                    "paid_at"
                                                                ]
                                                            )
                                                        )
                                                    )
                                                ) ?>

                                            <?php else: ?>

                                            —

                                            <?php endif; ?>

                                        </td>


                                        <!-- CREATED -->

                                        <td>

                                            <?php if (
                                                !empty(
                                                    $payment[
                                                        "created_at"
                                                    ]
                                                )
                                            ): ?>

                                            <?= e(
                                                    date(
                                                        "M d, Y H:i",
                                                        strtotime(
                                                            (string)(
                                                                $payment[
                                                                    "created_at"
                                                                ]
                                                            )
                                                        )
                                                    )
                                                ) ?>

                                            <?php else: ?>

                                            —

                                            <?php endif; ?>

                                        </td>


                                        <!-- ACTIONS -->

                                        <td>

                                            <div class="actions">


                                                <!-- EDIT -->

                                                <a href="payment_edit.php?id=<?= (int)$payment["id"] ?>"
                                                    class="action edit" title="Edit Payment">
                                                    ✏️
                                                </a>


                                                <!-- DELETE -->

                                                <?php if (
                                                    $paymentStatus
                                                    !== "paid"
                                                ): ?>

                                                <form method="POST" style="margin:0;"
                                                    onsubmit="return confirmDelete();">

                                                    <input type="hidden" name="action" value="delete_payment">

                                                    <input type="hidden" name="id" value="<?= (int)$payment["id"] ?>">

                                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                                                    <button type="submit" class="action delete" title="Delete Payment">
                                                        🗑️
                                                    </button>

                                                </form>

                                                <?php endif; ?>


                                            </div>

                                        </td>

                                    </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                        <?php endif; ?>

                    </div>

                </div>

            </section>

        </main>

    </div>


    <script>
    function toggleSidebar() {

        const sidebar =
            document.getElementById("sidebar");

        const overlay =
            document.getElementById(
                "sidebarOverlay"
            );

        if (sidebar) {

            sidebar.classList.toggle(
                "show"
            );
        }

        if (overlay) {

            overlay.classList.toggle(
                "show"
            );
        }
    }


    function confirmDelete() {

        return confirm(
            "Are you sure you want to delete this payment?"
        );
    }
    </script>

<?php
$pageContent = ob_get_clean();
$pageContent .= '<style>.main-content>.topbar{display:none!important}.main-content{margin:0!important;padding:0!important}</style>';
require_once dirname(__DIR__) . '/includes/header-sidebar.php';
?>
