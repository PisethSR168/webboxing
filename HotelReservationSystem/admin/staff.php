<?php
declare(strict_types=1);

require_once __DIR__ . '/_admin.php';

$userName = $_SESSION['user']['name'] ?? 'Admin';
$userInitial = strtoupper(substr($userName, 0, 1));
$userRole = 'Administrator';

$notificationCount = 0;
$pendingReservations = 0;
$maintenanceRooms = 0;

ob_start();
?>
<?php

/*
|--------------------------------------------------------------------------
| ADMIN - STAFF MANAGEMENT
|--------------------------------------------------------------------------
*/

session_start();

require_once "../config/database.php";


/*
|--------------------------------------------------------------------------
| ADMIN AUTHENTICATION
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION["user"]) ||
    strtolower($_SESSION["user"]["role"] ?? "") !== "admin"
) {
    header("Location: ../auth/login.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| SEARCH / FILTER
|--------------------------------------------------------------------------
*/

$search = trim($_GET["search"] ?? "");

$status = strtolower(
    trim($_GET["status"] ?? "")
);


/*
|--------------------------------------------------------------------------
| BUILD QUERY
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        u.id,
        u.name,
        u.email,
        u.phone,
        u.status,
        u.created_at,
        h.name AS hotel_name
    FROM users u
    LEFT JOIN hotels h
        ON h.id = u.hotel_id
    WHERE LOWER(u.role) = 'staff'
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
            u.name LIKE :search
            OR u.email LIKE :search
            OR u.phone LIKE :search
            OR h.name LIKE :search
        )
    ";

    $params["search"] = "%" . $search . "%";
}


/*
|--------------------------------------------------------------------------
| STATUS FILTER
|--------------------------------------------------------------------------
*/

if (
    $status !== "" &&
    in_array(
        $status,
        ["active", "inactive"],
        true
    )
) {

    $sql .= "
        AND LOWER(u.status) = :status
    ";

    $params["status"] = $status;
}


/*
|--------------------------------------------------------------------------
| ORDER
|--------------------------------------------------------------------------
*/

$sql .= "
    ORDER BY u.id DESC
";


/*
|--------------------------------------------------------------------------
| GET STAFF
|--------------------------------------------------------------------------
*/

$staff = [];

try {

    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $staff =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (PDOException $e) {

    $staff = [];

}


/*
|--------------------------------------------------------------------------
| TOTAL STAFF
|--------------------------------------------------------------------------
*/

$totalStaff = 0;

try {

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM users
        WHERE LOWER(role) = 'staff'
    ");

    $totalStaff =
        (int)$stmt->fetchColumn();

} catch (PDOException $e) {

    $totalStaff = 0;

}


/*
|--------------------------------------------------------------------------
| ACTIVE STAFF
|--------------------------------------------------------------------------
*/

$activeStaff = 0;

try {

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM users
        WHERE LOWER(role) = 'staff'
        AND LOWER(status) = 'active'
    ");

    $activeStaff =
        (int)$stmt->fetchColumn();

} catch (PDOException $e) {

    $activeStaff = 0;

}


/*
|--------------------------------------------------------------------------
| INACTIVE STAFF
|--------------------------------------------------------------------------
*/

$inactiveStaff =
    max(
        0,
        $totalStaff - $activeStaff
    );


/*
|--------------------------------------------------------------------------
| HOTELS
|--------------------------------------------------------------------------
*/

$hotels = [];

try {

    $stmt = $pdo->query("
        SELECT
            id,
            name
        FROM hotels
        ORDER BY name ASC
    ");

    $hotels =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (PDOException $e) {

    $hotels = [];

}


/*
|--------------------------------------------------------------------------
| SAFE ESCAPE
|--------------------------------------------------------------------------
*/

function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

?>


<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        Staff - We Booking
    </title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>


<body>

    <?php require_once "../includes/sidebar.php"; ?>


    <div class="page-wrapper">


        <div class="form-container" style="max-width: 1400px;">


            <!-- =====================================================
             HEADER
        ====================================================== -->

            <div class="form-header">

                <div>

                    <span class="form-label">
                        STAFF MANAGEMENT
                    </span>

                    <h1>
                        Staff
                    </h1>

                    <p>
                        Manage hotel staff members and their accounts.
                    </p>

                </div>


                <a href="staff_create.php" class="add-hotel-btn">
                    + Add Staff
                </a>

            </div>


            <!-- =====================================================
             STATISTICS
        ====================================================== -->

            <div class="stats-grid" style="margin-bottom: 25px;">


                <!-- TOTAL -->

                <div class="stat-card blue">

                    <div class="stat-icon">
                        👨‍🔧
                    </div>

                    <div>

                        <span>
                            Total Staff
                        </span>

                        <strong>
                            <?= number_format($totalStaff) ?>
                        </strong>

                        <small>
                            All staff members
                        </small>

                    </div>

                </div>


                <!-- ACTIVE -->

                <div class="stat-card green">

                    <div class="stat-icon">
                        ✓
                    </div>

                    <div>

                        <span>
                            Active Staff
                        </span>

                        <strong>
                            <?= number_format($activeStaff) ?>
                        </strong>

                        <small>
                            Currently active
                        </small>

                    </div>

                </div>


                <!-- INACTIVE -->

                <div class="stat-card orange">

                    <div class="stat-icon">
                        ⏸
                    </div>

                    <div>

                        <span>
                            Inactive Staff
                        </span>

                        <strong>
                            <?= number_format($inactiveStaff) ?>
                        </strong>

                        <small>
                            Disabled accounts
                        </small>

                    </div>

                </div>


                <!-- HOTELS -->

                <div class="stat-card purple">

                    <div class="stat-icon">
                        🏨
                    </div>

                    <div>

                        <span>
                            Hotels
                        </span>

                        <strong>
                            <?= number_format(count($hotels)) ?>
                        </strong>

                        <small>
                            Available hotels
                        </small>

                    </div>

                </div>

            </div>


            <!-- =====================================================
             SEARCH / FILTER
        ====================================================== -->

            <div class="panel">


                <div class="panel-header">

                    <div>

                        <span>
                            STAFF
                        </span>

                        <h3>
                            Staff Directory
                        </h3>

                    </div>

                </div>


                <form method="GET" style="
                    display:flex;
                    gap:12px;
                    flex-wrap:wrap;
                    margin-bottom:20px;
                ">


                    <!-- SEARCH -->

                    <div class="search-box" style="flex:1; min-width:250px;">

                        <span>
                            🔍
                        </span>

                        <input type="text" name="search" value="<?= e($search) ?>"
                            placeholder="Search name, email, phone or hotel...">

                    </div>


                    <!-- STATUS -->

                    <select name="status" style="
                        min-width:160px;
                        padding:12px 15px;
                        border:1px solid #ddd;
                        border-radius:10px;
                    ">

                        <option value="">
                            All Status
                        </option>

                        <option value="active" <?= $status === "active"
                            ? "selected"
                            : ""
                        ?>>
                            Active
                        </option>

                        <option value="inactive" <?= $status === "inactive"
                            ? "selected"
                            : ""
                        ?>>
                            Inactive
                        </option>

                    </select>


                    <!-- BUTTON -->

                    <button type="submit" class="save-btn">
                        🔍 Search
                    </button>


                    <!-- RESET -->

                    <?php if (
                    $search !== "" ||
                    $status !== ""
                ): ?>

                    <a href="staff.php" class="cancel-btn">
                        Reset
                    </a>

                    <?php endif; ?>


                </form>


                <!-- =================================================
                 TABLE
            ================================================== -->

                <div style="
                    width:100%;
                    overflow-x:auto;
                ">

                    <table style="
                        width:100%;
                        border-collapse:collapse;
                        min-width:900px;
                    ">

                        <thead>

                            <tr style="
                                background:#f8fafc;
                                border-bottom:1px solid #e5e7eb;
                            ">

                                <th style="
                                    padding:15px;
                                    text-align:left;
                                ">
                                    Staff
                                </th>

                                <th style="
                                    padding:15px;
                                    text-align:left;
                                ">
                                    Contact
                                </th>

                                <th style="
                                    padding:15px;
                                    text-align:left;
                                ">
                                    Hotel
                                </th>

                                <th style="
                                    padding:15px;
                                    text-align:center;
                                ">
                                    Status
                                </th>

                                <th style="
                                    padding:15px;
                                    text-align:left;
                                ">
                                    Created
                                </th>

                                <th style="
                                    padding:15px;
                                    text-align:center;
                                ">
                                    Actions
                                </th>

                            </tr>

                        </thead>


                        <tbody>


                            <?php if (empty($staff)): ?>


                            <tr>

                                <td colspan="6" style="
                                    padding:60px 20px;
                                    text-align:center;
                                ">

                                    <div style="
                                        font-size:50px;
                                        margin-bottom:10px;
                                    ">
                                        👨‍🔧
                                    </div>

                                    <h3>
                                        No staff found
                                    </h3>

                                    <p style="
                                        color:#64748b;
                                        margin-bottom:20px;
                                    ">
                                        <?php if (
                                        $search !== "" ||
                                        $status !== ""
                                    ): ?>

                                        Try changing your search
                                        or filter.

                                        <?php else: ?>

                                        Add your first staff member.

                                        <?php endif; ?>
                                    </p>


                                    <a href="staff_create.php" class="add-hotel-btn">
                                        + Add Staff
                                    </a>

                                </td>

                            </tr>


                            <?php else: ?>


                            <?php foreach (
                            $staff
                            as $member
                        ): ?>


                            <?php

                            $staffName =
                                $member["name"]
                                ?? "Staff";

                            $initial =
                                strtoupper(
                                    substr(
                                        $staffName,
                                        0,
                                        1
                                    )
                                );

                            $memberStatus =
                                strtolower(
                                    $member["status"]
                                    ?? "active"
                                );

                            $statusClass =
                                $memberStatus === "active"
                                ? "confirmed"
                                : "cancelled";

                            ?>


                            <tr style="
                                    border-bottom:1px solid #eef2f7;
                                ">


                                <!-- STAFF -->

                                <td style="padding:15px;">

                                    <div style="
                                            display:flex;
                                            align-items:center;
                                            gap:12px;
                                        ">

                                        <div style="
                                                width:44px;
                                                height:44px;
                                                border-radius:50%;
                                                display:flex;
                                                align-items:center;
                                                justify-content:center;
                                                background:#e0f2fe;
                                                color:#0369a1;
                                                font-weight:700;
                                            ">

                                            <?= e($initial) ?>

                                        </div>


                                        <div>

                                            <strong>
                                                <?= e($staffName) ?>
                                            </strong>

                                            <small style="
                                                    display:block;
                                                    color:#64748b;
                                                    margin-top:3px;
                                                ">
                                                Staff #<?= e($member["id"]) ?>
                                            </small>

                                        </div>

                                    </div>

                                </td>


                                <!-- CONTACT -->

                                <td style="padding:15px;">

                                    <div>

                                        <strong>
                                            <?= e(
                                                $member["email"]
                                                ?? "-"
                                            ) ?>
                                        </strong>

                                        <small style="
                                                display:block;
                                                color:#64748b;
                                                margin-top:4px;
                                            ">
                                            📞
                                            <?= e(
                                                $member["phone"]
                                                ?? "-"
                                            ) ?>
                                        </small>

                                    </div>

                                </td>


                                <!-- HOTEL -->

                                <td style="padding:15px;">

                                    <?php if (
                                        !empty(
                                            $member["hotel_name"]
                                        )
                                    ): ?>

                                    🏨
                                    <?= e(
                                            $member["hotel_name"]
                                        ) ?>

                                    <?php else: ?>

                                    <span style="
                                                color:#94a3b8;
                                            ">
                                        Not assigned
                                    </span>

                                    <?php endif; ?>

                                </td>


                                <!-- STATUS -->

                                <td style="
                                        padding:15px;
                                        text-align:center;
                                    ">

                                    <span class="status <?= $statusClass ?>">

                                        <?= ucfirst(
                                            e($memberStatus)
                                        ) ?>

                                    </span>

                                </td>


                                <!-- CREATED -->

                                <td style="padding:15px;">

                                    <span style="
                                            color:#64748b;
                                        ">

                                        <?= !empty(
                                            $member["created_at"]
                                        )
                                            ? date(
                                                "M d, Y",
                                                strtotime(
                                                    $member["created_at"]
                                                )
                                            )
                                            : "-"
                                        ?>

                                    </span>

                                </td>


                                <!-- ACTIONS -->

                                <td style="
                                        padding:15px;
                                        text-align:center;
                                        white-space:nowrap;
                                    ">

                                    <a href="staff_edit.php?id=<?= e($member["id"]) ?>" style="
                                            display:inline-flex;
                                            align-items:center;
                                            justify-content:center;
                                            width:38px;
                                            height:38px;
                                            border-radius:8px;
                                            background:#eff6ff;
                                            color:#2563eb;
                                            text-decoration:none;
                                            margin-right:5px;
                                        " title="Edit">
                                        ✏️
                                    </a>


                                    <a href="staff_delete.php?id=<?= e($member["id"]) ?>" onclick="
                                            return confirm(
                                                'Are you sure you want to delete this staff account?'
                                            );
                                        " style="
                                            display:inline-flex;
                                            align-items:center;
                                            justify-content:center;
                                            width:38px;
                                            height:38px;
                                            border-radius:8px;
                                            background:#fef2f2;
                                            color:#dc2626;
                                            text-decoration:none;
                                        " title="Delete">
                                        🗑️
                                    </a>

                                </td>


                            </tr>


                            <?php endforeach; ?>


                            <?php endif; ?>


                        </tbody>

                    </table>

                </div>


            </div>


        </div>


    </div>


</body>

</html>
<?php
$pageContent = ob_get_clean();

require_once dirname(__DIR__) . '/includes/header-sidebar.php';
?>