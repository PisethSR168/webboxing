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
?><?php

/*
|--------------------------------------------------------------------------
| ADMIN - USER MANAGEMENT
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
| HELPER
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


/*
|--------------------------------------------------------------------------
| SEARCH / FILTER
|--------------------------------------------------------------------------
*/

$search = trim(
    $_GET["search"] ?? ""
);

$role = strtolower(
    trim($_GET["role"] ?? "")
);

$status = strtolower(
    trim($_GET["status"] ?? "")
);


/*
|--------------------------------------------------------------------------
| USER QUERY
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        u.id,
        u.name,
        u.email,
        u.phone,
        u.role,
        u.status,
        u.hotel_id,
        u.created_at,
        h.name AS hotel_name
    FROM users u
    LEFT JOIN hotels h
        ON h.id = u.hotel_id
    WHERE 1 = 1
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
        )
    ";

    $params["search"] =
        "%" . $search . "%";
}


/*
|--------------------------------------------------------------------------
| ROLE FILTER
|--------------------------------------------------------------------------
*/

$allowedRoles = [
    "admin",
    "manager",
    "staff",
    "user"
];

if (
    $role !== "" &&
    in_array(
        $role,
        $allowedRoles,
        true
    )
) {

    $sql .= "
        AND LOWER(u.role) = :role
    ";

    $params["role"] = $role;
}


/*
|--------------------------------------------------------------------------
| STATUS FILTER
|--------------------------------------------------------------------------
*/

$allowedStatuses = [
    "active",
    "inactive"
];

if (
    $status !== "" &&
    in_array(
        $status,
        $allowedStatuses,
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
| GET USERS
|--------------------------------------------------------------------------
*/

$users = [];

try {

    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $users =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (PDOException $e) {

    $users = [];

}


/*
|--------------------------------------------------------------------------
| STATISTICS
|--------------------------------------------------------------------------
*/

$totalUsers = 0;
$totalAdmins = 0;
$totalManagers = 0;
$totalStaff = 0;
$totalNormalUsers = 0;
$totalActive = 0;
$totalInactive = 0;


/*
|--------------------------------------------------------------------------
| TOTAL USERS
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM users
    ");

    $totalUsers =
        (int)$stmt->fetchColumn();

} catch (PDOException $e) {

    $totalUsers = 0;

}


/*
|--------------------------------------------------------------------------
| ADMINS
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM users
        WHERE LOWER(role) = 'admin'
    ");

    $totalAdmins =
        (int)$stmt->fetchColumn();

} catch (PDOException $e) {

    $totalAdmins = 0;

}


/*
|--------------------------------------------------------------------------
| MANAGERS
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM users
        WHERE LOWER(role) = 'manager'
    ");

    $totalManagers =
        (int)$stmt->fetchColumn();

} catch (PDOException $e) {

    $totalManagers = 0;

}


/*
|--------------------------------------------------------------------------
| STAFF
|--------------------------------------------------------------------------
*/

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
| NORMAL USERS
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM users
        WHERE LOWER(role) = 'user'
    ");

    $totalNormalUsers =
        (int)$stmt->fetchColumn();

} catch (PDOException $e) {

    $totalNormalUsers = 0;

}


/*
|--------------------------------------------------------------------------
| ACTIVE USERS
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM users
        WHERE LOWER(status) = 'active'
    ");

    $totalActive =
        (int)$stmt->fetchColumn();

} catch (PDOException $e) {

    $totalActive = 0;

}


/*
|--------------------------------------------------------------------------
| INACTIVE USERS
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM users
        WHERE LOWER(status) = 'inactive'
    ");

    $totalInactive =
        (int)$stmt->fetchColumn();

} catch (PDOException $e) {

    $totalInactive = 0;

}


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

?>


<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        Users - We Booking
    </title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>


<body>

    <?php require_once "../includes/sidebar.php"; ?>


    <div class="page-wrapper">


        <div class="form-container" style="max-width:1400px;">


            <!-- =====================================================
             HEADER
        ====================================================== -->

            <div class="form-header">

                <div>

                    <span class="form-label">
                        USER MANAGEMENT
                    </span>

                    <h1>
                        Users
                    </h1>

                    <p>
                        Manage all user accounts and permissions.
                    </p>

                </div>


                <a href="user_create.php" class="add-hotel-btn">
                    + Add User
                </a>

            </div>


            <!-- =====================================================
             STATISTICS
        ====================================================== -->

            <div class="stats-grid" style="margin-bottom:25px;">


                <!-- TOTAL -->

                <div class="stat-card blue">

                    <div class="stat-icon">
                        👥
                    </div>

                    <div>

                        <span>
                            Total Users
                        </span>

                        <strong>
                            <?= number_format(
                            $totalUsers
                        ) ?>
                        </strong>

                        <small>
                            All accounts
                        </small>

                    </div>

                </div>


                <!-- ADMIN -->

                <div class="stat-card purple">

                    <div class="stat-icon">
                        👑
                    </div>

                    <div>

                        <span>
                            Admins
                        </span>

                        <strong>
                            <?= number_format(
                            $totalAdmins
                        ) ?>
                        </strong>

                        <small>
                            System administrators
                        </small>

                    </div>

                </div>


                <!-- MANAGERS -->

                <div class="stat-card green">

                    <div class="stat-icon">
                        👨‍💼
                    </div>

                    <div>

                        <span>
                            Managers
                        </span>

                        <strong>
                            <?= number_format(
                            $totalManagers
                        ) ?>
                        </strong>

                        <small>
                            Hotel managers
                        </small>

                    </div>

                </div>


                <!-- STAFF -->

                <div class="stat-card orange">

                    <div class="stat-icon">
                        👨‍🔧
                    </div>

                    <div>

                        <span>
                            Staff
                        </span>

                        <strong>
                            <?= number_format(
                            $totalStaff
                        ) ?>
                        </strong>

                        <small>
                            Hotel staff
                        </small>

                    </div>

                </div>

            </div>


            <!-- =====================================================
             SECONDARY STATISTICS
        ====================================================== -->

            <div class="mini-stats" style="margin-bottom:25px;">


                <div>

                    <span>
                        👤
                    </span>

                    <div>

                        <small>
                            Normal Users
                        </small>

                        <strong>
                            <?= number_format(
                            $totalNormalUsers
                        ) ?>
                        </strong>

                    </div>

                </div>


                <div>

                    <span>
                        🟢
                    </span>

                    <div>

                        <small>
                            Active
                        </small>

                        <strong>
                            <?= number_format(
                            $totalActive
                        ) ?>
                        </strong>

                    </div>

                </div>


                <div>

                    <span>
                        🔴
                    </span>

                    <div>

                        <small>
                            Inactive
                        </small>

                        <strong>
                            <?= number_format(
                            $totalInactive
                        ) ?>
                        </strong>

                    </div>

                </div>


                <div>

                    <span>
                        🏨
                    </span>

                    <div>

                        <small>
                            Hotels
                        </small>

                        <strong>
                            <?= number_format(
                            count($hotels)
                        ) ?>
                        </strong>

                    </div>

                </div>


            </div>


            <!-- =====================================================
             USER DIRECTORY
        ====================================================== -->

            <div class="panel">


                <div class="panel-header">

                    <div>

                        <span>
                            SYSTEM USERS
                        </span>

                        <h3>
                            User Directory
                        </h3>

                    </div>

                </div>


                <!-- =================================================
                 SEARCH / FILTER
            ================================================== -->

                <form method="GET" style="
                    display:flex;
                    gap:12px;
                    flex-wrap:wrap;
                    margin-bottom:20px;
                ">


                    <!-- SEARCH -->

                    <div class="search-box" style="
                        flex:1;
                        min-width:250px;
                    ">

                        <span>
                            🔍
                        </span>

                        <input type="text" name="search" value="<?= e($search) ?>"
                            placeholder="Search name, email or phone...">

                    </div>


                    <!-- ROLE -->

                    <select name="role" style="
                        min-width:160px;
                        padding:12px 15px;
                        border:1px solid #ddd;
                        border-radius:10px;
                    ">

                        <option value="">
                            All Roles
                        </option>

                        <option value="admin" <?= $role === "admin"
                            ? "selected"
                            : ""
                        ?>>
                            Admin
                        </option>

                        <option value="manager" <?= $role === "manager"
                            ? "selected"
                            : ""
                        ?>>
                            Manager
                        </option>

                        <option value="staff" <?= $role === "staff"
                            ? "selected"
                            : ""
                        ?>>
                            Staff
                        </option>

                        <option value="user" <?= $role === "user"
                            ? "selected"
                            : ""
                        ?>>
                            User
                        </option>

                    </select>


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


                    <!-- SEARCH BUTTON -->

                    <button type="submit" class="save-btn">
                        🔍 Search
                    </button>


                    <!-- RESET -->

                    <?php if (
                    $search !== "" ||
                    $role !== "" ||
                    $status !== ""
                ): ?>

                    <a href="users.php" class="cancel-btn">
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
                        min-width:1000px;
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
                                    User
                                </th>

                                <th style="
                                    padding:15px;
                                    text-align:left;
                                ">
                                    Contact
                                </th>

                                <th style="
                                    padding:15px;
                                    text-align:center;
                                ">
                                    Role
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


                            <?php if (empty($users)): ?>


                            <tr>

                                <td colspan="7" style="
                                    padding:60px 20px;
                                    text-align:center;
                                ">

                                    <div style="
                                        font-size:50px;
                                        margin-bottom:10px;
                                    ">
                                        👥
                                    </div>

                                    <h3>
                                        No users found
                                    </h3>

                                    <p style="
                                        color:#64748b;
                                        margin-bottom:20px;
                                    ">

                                        <?php if (
                                        $search !== "" ||
                                        $role !== "" ||
                                        $status !== ""
                                    ): ?>

                                        Try changing your
                                        search or filters.

                                        <?php else: ?>

                                        No user accounts
                                        available.

                                        <?php endif; ?>

                                    </p>


                                    <a href="user_create.php" class="add-hotel-btn">
                                        + Add User
                                    </a>

                                </td>

                            </tr>


                            <?php else: ?>


                            <?php foreach (
                            $users
                            as $user
                        ): ?>


                            <?php

                            $userName =
                                $user["name"]
                                ?? "User";

                            $initial =
                                strtoupper(
                                    substr(
                                        $userName,
                                        0,
                                        1
                                    )
                                );

                            $userRole =
                                strtolower(
                                    $user["role"]
                                    ?? "user"
                                );

                            $userStatus =
                                strtolower(
                                    $user["status"]
                                    ?? "active"
                                );


                            /*
                             * Role color
                             */

                            $roleClass =
                                "user-role";

                            if (
                                $userRole === "admin"
                            ) {

                                $roleClass =
                                    "admin-role";

                            } elseif (
                                $userRole === "manager"
                            ) {

                                $roleClass =
                                    "manager-role";

                            } elseif (
                                $userRole === "staff"
                            ) {

                                $roleClass =
                                    "staff-role";

                            }


                            /*
                             * Status
                             */

                            $statusClass =
                                $userStatus === "active"
                                ? "confirmed"
                                : "cancelled";

                            ?>


                            <tr style="
                                    border-bottom:1px solid #eef2f7;
                                ">


                                <!-- USER -->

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
                                                background:#eef2ff;
                                                color:#4f46e5;
                                                font-weight:700;
                                            ">

                                            <?= e($initial) ?>

                                        </div>


                                        <div>

                                            <strong>
                                                <?= e($userName) ?>
                                            </strong>

                                            <small style="
                                                    display:block;
                                                    color:#64748b;
                                                    margin-top:3px;
                                                ">

                                                User #<?= e(
                                                    $user["id"]
                                                ) ?>

                                            </small>

                                        </div>

                                    </div>

                                </td>


                                <!-- CONTACT -->

                                <td style="padding:15px;">

                                    <strong>
                                        <?= e(
                                            $user["email"]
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
                                            $user["phone"]
                                            ?? "-"
                                        ) ?>

                                    </small>

                                </td>


                                <!-- ROLE -->

                                <td style="
                                        padding:15px;
                                        text-align:center;
                                    ">

                                    <span class="<?= e($roleClass) ?>" style="
                                            display:inline-block;
                                            padding:6px 12px;
                                            border-radius:20px;
                                            font-size:12px;
                                            font-weight:600;

                                            <?php if (
                                                $userRole === "admin"
                                            ): ?>

                                                background:#fef3c7;
                                                color:#92400e;

                                            <?php elseif (
                                                $userRole === "manager"
                                            ): ?>

                                                background:#ede9fe;
                                                color:#6d28d9;

                                            <?php elseif (
                                                $userRole === "staff"
                                            ): ?>

                                                background:#dbeafe;
                                                color:#1d4ed8;

                                            <?php else: ?>

                                                background:#dcfce7;
                                                color:#166534;

                                            <?php endif; ?>
                                        ">

                                        <?php
                                        echo ucfirst(
                                            e($userRole)
                                        );
                                        ?>

                                    </span>

                                </td>


                                <!-- HOTEL -->

                                <td style="padding:15px;">

                                    <?php if (
                                        !empty(
                                            $user["hotel_name"]
                                        )
                                    ): ?>

                                    🏨
                                    <?= e(
                                            $user["hotel_name"]
                                        ) ?>

                                    <?php else: ?>

                                    <span style="
                                                color:#94a3b8;
                                            ">
                                        —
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
                                            e($userStatus)
                                        ) ?>

                                    </span>

                                </td>


                                <!-- CREATED -->

                                <td style="padding:15px;">

                                    <span style="
                                            color:#64748b;
                                        ">

                                        <?= !empty(
                                            $user["created_at"]
                                        )
                                            ? date(
                                                "M d, Y",
                                                strtotime(
                                                    $user["created_at"]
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

                                    <!-- EDIT -->

                                    <a href="user_edit.php?id=<?= e($user["id"]) ?>" style="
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
                                        " title="Edit User">
                                        ✏️
                                    </a>


                                    <!-- DELETE -->

                                    <?php
                                    $currentUserId =
                                        (int)(
                                            $_SESSION["user"]["id"]
                                            ?? 0
                                        );

                                    $thisUserId =
                                        (int)$user["id"];
                                    ?>


                                    <?php if (
                                        $currentUserId !==
                                        $thisUserId
                                    ): ?>

                                    <a href="user_delete.php?id=<?= e($user["id"]) ?>" onclick="
                                                return confirm(
                                                    'Are you sure you want to delete this user?'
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
                                            " title="Delete User">
                                        🗑️
                                    </a>

                                    <?php else: ?>

                                    <span style="
                                                display:inline-flex;
                                                align-items:center;
                                                justify-content:center;
                                                width:38px;
                                                height:38px;
                                                border-radius:8px;
                                                background:#f1f5f9;
                                                color:#94a3b8;
                                            " title="Current logged-in account">
                                        🔒
                                    </span>

                                    <?php endif; ?>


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