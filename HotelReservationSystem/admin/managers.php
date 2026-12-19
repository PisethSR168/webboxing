<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTELPRO - MANAGER MANAGEMENT
|--------------------------------------------------------------------------
| File: admin/managers.php
|
| Full CRUD:
| CREATE
| READ
| UPDATE
| DELETE
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . "/config/database.php";

/*
|--------------------------------------------------------------------------
| AUTHENTICATION
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION["user"]) ||
    strtolower(trim((string)($_SESSION["user"]["role"] ?? ""))) !== "admin"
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

function redirect(string $url): never
{
    header("Location: " . $url);
    exit;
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
| FLASH MESSAGE
|--------------------------------------------------------------------------
*/

$successMessage = $_SESSION["success"] ?? "";
$errorMessage   = $_SESSION["error"] ?? "";

unset(
    $_SESSION["success"],
    $_SESSION["error"]
);

/*
|--------------------------------------------------------------------------
| DELETE MANAGER
|--------------------------------------------------------------------------
*/

if (
    isset($_GET["delete"]) &&
    ctype_digit((string)$_GET["delete"])
) {

    $managerId = (int)$_GET["delete"];

    try {

        /*
        | Only delete manager role
        */

        $stmt = $pdo->prepare("
            SELECT id
            FROM users
            WHERE id = ?
            AND LOWER(role) = 'manager'
            LIMIT 1
        ");

        $stmt->execute([
            $managerId
        ]);

        if (!$stmt->fetch()) {

            $_SESSION["error"] =
                "Manager not found.";

            redirect("managers.php");
        }

        /*
        | Prevent deleting yourself
        */

        if (
            $managerId ===
            (int)($_SESSION["user"]["id"] ?? 0)
        ) {

            $_SESSION["error"] =
                "You cannot delete your own account.";

            redirect("managers.php");
        }

        /*
        | Delete manager
        */

        $delete = $pdo->prepare("
            DELETE FROM users
            WHERE id = ?
            AND LOWER(role) = 'manager'
        ");

        $delete->execute([
            $managerId
        ]);

        $_SESSION["success"] =
            "Manager deleted successfully.";

    } catch (Throwable $e) {

        error_log(
            "Manager delete error: " .
            $e->getMessage()
        );

        $_SESSION["error"] =
            "Unable to delete manager.";
    }

    redirect("managers.php");
}

/*
|--------------------------------------------------------------------------
| CREATE / UPDATE
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    /*
    |--------------------------------------------------------------------------
    | CSRF
    |--------------------------------------------------------------------------
    */

    $postedToken =
        (string)($_POST["csrf_token"] ?? "");

    if (
        empty($_SESSION["csrf_token"]) ||
        !hash_equals(
            $_SESSION["csrf_token"],
            $postedToken
        )
    ) {

        $_SESSION["error"] =
            "Invalid security token. Please try again.";

        redirect("managers.php");
    }

    /*
    |--------------------------------------------------------------------------
    | FORM DATA
    |--------------------------------------------------------------------------
    */

    $id = (int)(
        $_POST["id"] ?? 0
    );

    $name = trim(
        (string)(
            $_POST["name"] ?? ""
        )
    );

    $username = trim(
        (string)(
            $_POST["username"] ?? ""
        )
    );

    $email = trim(
        (string)(
            $_POST["email"] ?? ""
        )
    );

    $phone = trim(
        (string)(
            $_POST["phone"] ?? ""
        )
    );

    $password = (string)(
        $_POST["password"] ?? ""
    );

    $hotelId = (int)(
        $_POST["hotel_id"] ?? 0
    );

    $status = strtolower(
        trim(
            (string)(
                $_POST["status"] ?? "active"
            )
        )
    );

    /*
    |--------------------------------------------------------------------------
    | VALIDATION
    |--------------------------------------------------------------------------
    */

    if ($name === "") {

        $_SESSION["error"] =
            "Manager name is required.";

        redirect(
            $id > 0
                ? "managers.php?edit=" . $id
                : "managers.php"
        );
    }

    if (mb_strlen($name) < 2) {

        $_SESSION["error"] =
            "Manager name must contain at least 2 characters.";

        redirect(
            $id > 0
                ? "managers.php?edit=" . $id
                : "managers.php"
        );
    }

    if ($username === "") {

        $_SESSION["error"] =
            "Username is required.";

        redirect(
            $id > 0
                ? "managers.php?edit=" . $id
                : "managers.php"
        );
    }

    if (!preg_match(
        '/^[A-Za-z0-9._-]{3,50}$/',
        $username
    )) {

        $_SESSION["error"] =
            "Username must contain 3-50 letters, numbers, dots, underscores or hyphens.";

        redirect(
            $id > 0
                ? "managers.php?edit=" . $id
                : "managers.php"
        );
    }

    if (
        $email === "" ||
        !filter_var(
            $email,
            FILTER_VALIDATE_EMAIL
        )
    ) {

        $_SESSION["error"] =
            "Please enter a valid email address.";

        redirect(
            $id > 0
                ? "managers.php?edit=" . $id
                : "managers.php"
        );
    }

    if (!in_array(
        $status,
        ["active", "inactive"],
        true
    )) {

        $_SESSION["error"] =
            "Invalid manager status.";

        redirect(
            $id > 0
                ? "managers.php?edit=" . $id
                : "managers.php"
        );
    }

    /*
    |--------------------------------------------------------------------------
    | PASSWORD VALIDATION
    |--------------------------------------------------------------------------
    */

    if ($id === 0 && $password === "") {

        $_SESSION["error"] =
            "Password is required when creating a manager.";

        redirect("managers.php");
    }

    if (
        $password !== "" &&
        strlen($password) < 6
    ) {

        $_SESSION["error"] =
            "Password must contain at least 6 characters.";

        redirect(
            $id > 0
                ? "managers.php?edit=" . $id
                : "managers.php"
        );
    }

    /*
    |--------------------------------------------------------------------------
    | DUPLICATE USERNAME
    |--------------------------------------------------------------------------
    */

    try {

        $stmt = $pdo->prepare("
            SELECT id
            FROM users
            WHERE LOWER(username) = LOWER(?)
            AND id != ?
            LIMIT 1
        ");

        $stmt->execute([
            $username,
            $id
        ]);

        if ($stmt->fetch()) {

            $_SESSION["error"] =
                "Username already exists.";

            redirect(
                $id > 0
                    ? "managers.php?edit=" . $id
                    : "managers.php"
            );
        }

    } catch (Throwable $e) {

        /*
        | Some databases may not have username.
        | Continue and validate email instead.
        */
    }

    /*
    |--------------------------------------------------------------------------
    | DUPLICATE EMAIL
    |--------------------------------------------------------------------------
    */

    try {

        $stmt = $pdo->prepare("
            SELECT id
            FROM users
            WHERE LOWER(email) = LOWER(?)
            AND id != ?
            LIMIT 1
        ");

        $stmt->execute([
            $email,
            $id
        ]);

        if ($stmt->fetch()) {

            $_SESSION["error"] =
                "Email already exists.";

            redirect(
                $id > 0
                    ? "managers.php?edit=" . $id
                    : "managers.php"
            );
        }

    } catch (Throwable $e) {

        error_log(
            "Email duplicate check: " .
            $e->getMessage()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | HOTEL VALIDATION
    |--------------------------------------------------------------------------
    */

    if ($hotelId > 0) {

        try {

            $stmt = $pdo->prepare("
                SELECT id
                FROM hotels
                WHERE id = ?
                LIMIT 1
            ");

            $stmt->execute([
                $hotelId
            ]);

            if (!$stmt->fetch()) {

                $_SESSION["error"] =
                    "Selected hotel does not exist.";

                redirect(
                    $id > 0
                        ? "managers.php?edit=" . $id
                        : "managers.php"
                );
            }

        } catch (Throwable $e) {

            $_SESSION["error"] =
                "Unable to validate selected hotel.";

            redirect(
                $id > 0
                    ? "managers.php?edit=" . $id
                    : "managers.php"
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CREATE / UPDATE DATABASE
    |--------------------------------------------------------------------------
    */

    try {

        /*
        |--------------------------------------------------------------------------
        | UPDATE
        |--------------------------------------------------------------------------
        */

        if ($id > 0) {

            /*
            | Make sure manager exists
            */

            $check = $pdo->prepare("
                SELECT id
                FROM users
                WHERE id = ?
                AND LOWER(role) = 'manager'
                LIMIT 1
            ");

            $check->execute([
                $id
            ]);

            if (!$check->fetch()) {

                $_SESSION["error"] =
                    "Manager not found.";

                redirect("managers.php");
            }

            /*
            | Password changed
            */

            if ($password !== "") {

                $passwordHash =
                    password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                $stmt = $pdo->prepare("
                    UPDATE users
                    SET
                        name = ?,
                        username = ?,
                        email = ?,
                        phone = ?,
                        password = ?,
                        hotel_id = ?,
                        status = ?
                    WHERE id = ?
                    AND LOWER(role) = 'manager'
                ");

                $stmt->execute([
                    $name,
                    $username,
                    $email,
                    $phone !== ""
                        ? $phone
                        : null,
                    $passwordHash,
                    $hotelId > 0
                        ? $hotelId
                        : null,
                    $status,
                    $id
                ]);

            } else {

                /*
                | Keep old password
                */

                $stmt = $pdo->prepare("
                    UPDATE users
                    SET
                        name = ?,
                        username = ?,
                        email = ?,
                        phone = ?,
                        hotel_id = ?,
                        status = ?
                    WHERE id = ?
                    AND LOWER(role) = 'manager'
                ");

                $stmt->execute([
                    $name,
                    $username,
                    $email,
                    $phone !== ""
                        ? $phone
                        : null,
                    $hotelId > 0
                        ? $hotelId
                        : null,
                    $status,
                    $id
                ]);
            }

            $_SESSION["success"] =
                "Manager updated successfully.";

        } else {

            /*
            |--------------------------------------------------------------------------
            | CREATE
            |--------------------------------------------------------------------------
            */

            $passwordHash =
                password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

            $stmt = $pdo->prepare("
                INSERT INTO users
                (
                    name,
                    username,
                    email,
                    phone,
                    password,
                    role,
                    hotel_id,
                    status,
                    created_at
                )
                VALUES
                (
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    'manager',
                    ?,
                    ?,
                    NOW()
                )
            ");

            $stmt->execute([
                $name,
                $username,
                $email,
                $phone !== ""
                    ? $phone
                    : null,
                $passwordHash,
                $hotelId > 0
                    ? $hotelId
                    : null,
                $status
            ]);

            $_SESSION["success"] =
                "Manager created successfully.";
        }

    } catch (Throwable $e) {

        error_log(
            "Manager save error: " .
            $e->getMessage()
        );

        $_SESSION["error"] =
            "Unable to save manager. Please check your database structure.";
    }

    redirect("managers.php");
}

/*
|--------------------------------------------------------------------------
| EDIT MANAGER
|--------------------------------------------------------------------------
*/

$editManager = null;

if (
    isset($_GET["edit"]) &&
    ctype_digit((string)$_GET["edit"])
) {

    try {

        $stmt = $pdo->prepare("
            SELECT *
            FROM users
            WHERE id = ?
            AND LOWER(role) = 'manager'
            LIMIT 1
        ");

        $stmt->execute([
            (int)$_GET["edit"]
        ]);

        $editManager =
            $stmt->fetch(
                PDO::FETCH_ASSOC
            );

    } catch (Throwable $e) {

        $errorMessage =
            "Unable to load manager.";
    }
}

/*
|--------------------------------------------------------------------------
| SEARCH
|--------------------------------------------------------------------------
*/

$search = trim(
    (string)(
        $_GET["search"] ?? ""
    )
);

/*
|--------------------------------------------------------------------------
| LOAD HOTELS
|--------------------------------------------------------------------------
*/

$hotels = [];

try {

    $hotels = $pdo->query("
        SELECT
            id,
            name,
            location,
            status
        FROM hotels
        ORDER BY name ASC
    ")->fetchAll(
        PDO::FETCH_ASSOC
    );

} catch (Throwable $e) {

    $hotels = [];
}

/*
|--------------------------------------------------------------------------
| LOAD MANAGERS
|--------------------------------------------------------------------------
*/

$managers = [];

try {

    $sql = "
        SELECT
            u.id,
            u.name,
            u.username,
            u.email,
            u.phone,
            u.role,
            u.status,
            u.hotel_id,
            u.created_at,
            h.name AS hotel_name,
            h.location AS hotel_location

        FROM users u

        LEFT JOIN hotels h
            ON h.id = u.hotel_id

        WHERE LOWER(u.role) = 'manager'
    ";

    $params = [];

    if ($search !== "") {

        $sql .= "
            AND (
                u.name LIKE ?
                OR u.username LIKE ?
                OR u.email LIKE ?
                OR u.phone LIKE ?
                OR h.name LIKE ?
                OR h.location LIKE ?
            )
        ";

        $keyword =
            "%" . $search . "%";

        $params = [
            $keyword,
            $keyword,
            $keyword,
            $keyword,
            $keyword,
            $keyword
        ];
    }

    $sql .= "
        ORDER BY u.id DESC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $managers =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (Throwable $e) {

    error_log(
        "Manager list error: " .
        $e->getMessage()
    );

    $managers = [];
}

/*
|--------------------------------------------------------------------------
| STATISTICS
|--------------------------------------------------------------------------
*/

$totalManagers =
    count($managers);

$activeManagers = 0;
$inactiveManagers = 0;
$assignedHotels = 0;

foreach ($managers as $manager) {

    if (
        strtolower(
            (string)(
                $manager["status"] ?? ""
            )
        ) === "active"
    ) {
        $activeManagers++;
    } else {
        $inactiveManagers++;
    }

    if (
        !empty(
            $manager["hotel_id"]
        )
    ) {
        $assignedHotels++;
    }
}

$unassignedManagers =
    max(
        0,
        $totalManagers -
        $assignedHotels
    );

/*
|--------------------------------------------------------------------------
| CONTENT
|--------------------------------------------------------------------------
*/

ob_start();
?>

<style>
/* =========================================================
   MANAGER PAGE
========================================================= */

.manager-page {
    padding: 28px clamp(15px, 3vw, 35px) 45px;
}

/* =========================================================
   HEADER
========================================================= */

.manager-header {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 25px;
}

.manager-label {
    color: var(--primary);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.4px;
}

.manager-header h1 {
    margin: 5px 0;
    color: var(--text);
    font-size: clamp(24px, 3vw, 31px);
    letter-spacing: -.6px;
}

.manager-header p {
    margin: 0;
    color: var(--muted);
    font-size: 12px;
}

.add-manager-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 12px 17px;
    background: var(--primary);
    color: white;
    border-radius: 11px;
    text-decoration: none;
    font-size: 11px;
    font-weight: 800;
    box-shadow: 0 8px 22px rgba(79, 70, 229, .20);
    transition: .2s;
}

.add-manager-btn:hover {
    transform: translateY(-2px);
}

/* =========================================================
   ALERT
========================================================= */

.manager-alert {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 13px 16px;
    margin-bottom: 18px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 700;
}

.alert-success {
    color: #166534;
    background: #dcfce7;
    border: 1px solid #bbf7d0;
}

.alert-error {
    color: #991b1b;
    background: #fee2e2;
    border: 1px solid #fecaca;
}

/* =========================================================
   SUMMARY
========================================================= */

.manager-summary {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 20px;
}

.summary-card {
    position: relative;
    padding: 18px;
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 15px;
    box-shadow: var(--shadow);
    overflow: hidden;
}

.summary-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.summary-icon {
    width: 43px;
    height: 43px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 19px;
}

.summary-blue {
    background: #eff6ff;
}

.summary-green {
    background: #ecfdf5;
}

.summary-orange {
    background: #fff7ed;
}

.summary-purple {
    background: #f5f3ff;
}

.summary-label {
    margin-top: 14px;
    color: var(--muted);
    font-size: 10px;
    font-weight: 700;
}

.summary-value {
    margin-top: 4px;
    color: var(--text);
    font-size: 25px;
    font-weight: 800;
}

/* =========================================================
   FORM CARD
========================================================= */

.manager-form-card {
    margin-bottom: 20px;
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 15px;
    box-shadow: var(--shadow);
    overflow: hidden;
}

.manager-form-header {
    padding: 17px 20px;
    border-bottom: 1px solid var(--border);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.manager-form-header h3 {
    margin: 0;
    color: var(--text);
    font-size: 14px;
}

.manager-form-header small {
    color: var(--muted);
    font-size: 10px;
}

.manager-form {
    padding: 20px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
}

.form-group.full {
    grid-column: 1 / -1;
}

.form-group label {
    display: block;
    margin-bottom: 7px;
    color: var(--text2);
    font-size: 10px;
    font-weight: 800;
}

.form-group input,
.form-group select {
    width: 100%;
    box-sizing: border-box;
    padding: 11px 12px;
    border: 1px solid var(--border);
    border-radius: 10px;
    outline: none;
    background: var(--card);
    color: var(--text);
    font-size: 11px;
    transition: .2s;
}

.form-group input:focus,
.form-group select:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(99, 102, 241, .10);
}

.form-help {
    margin-top: 5px;
    color: var(--muted);
    font-size: 8px;
}

.form-actions {
    display: flex;
    gap: 9px;
    margin-top: 20px;
}

.btn-primary,
.btn-secondary {
    border: 0;
    border-radius: 10px;
    padding: 11px 17px;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
    text-decoration: none;
}

.btn-primary {
    background: var(--primary);
    color: white;
}

.btn-secondary {
    background: #e2e8f0;
    color: #334155;
}

/* =========================================================
   TOOLBAR
========================================================= */

.manager-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 15px;
    margin-bottom: 18px;
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 14px;
    box-shadow: var(--shadow);
}

.search-form {
    display: flex;
    align-items: center;
    gap: 8px;
    flex: 1;
    max-width: 650px;
}

.search-input {
    flex: 1;
    padding: 11px 13px;
    border: 1px solid var(--border);
    border-radius: 10px;
    outline: none;
    background: var(--card);
    color: var(--text);
    font-size: 11px;
}

.search-input:focus {
    border-color: var(--primary);
}

.search-btn {
    border: 0;
    padding: 11px 16px;
    border-radius: 10px;
    background: var(--primary);
    color: white;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
}

.reset-btn {
    padding: 10px 12px;
    color: var(--muted);
    text-decoration: none;
    font-size: 10px;
}

.manager-count {
    color: var(--muted);
    font-size: 10px;
}

.manager-count strong {
    color: var(--text);
    font-size: 15px;
}

/* =========================================================
   TABLE
========================================================= */

.manager-table-card {
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 15px;
    box-shadow: var(--shadow);
    overflow: hidden;
}

.table-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 17px 20px;
    border-bottom: 1px solid var(--border);
}

.table-header h3 {
    margin: 0;
    color: var(--text);
    font-size: 14px;
}

.table-header small {
    color: var(--muted);
    font-size: 9px;
}

.table-wrapper {
    overflow-x: auto;
}

.manager-table {
    width: 100%;
    min-width: 950px;
    border-collapse: collapse;
}

.manager-table th {
    padding: 12px 17px;
    background: rgba(100, 116, 139, .04);
    color: var(--muted);
    text-align: left;
    font-size: 8px;
    text-transform: uppercase;
    letter-spacing: .6px;
}

.manager-table td {
    padding: 14px 17px;
    border-top: 1px solid var(--border);
    color: var(--text2);
    font-size: 10px;
}

.manager-table tbody tr {
    transition: .15s;
}

.manager-table tbody tr:hover {
    background: rgba(99, 102, 241, .035);
}

/* =========================================================
   USER
========================================================= */

.manager-user {
    display: flex;
    align-items: center;
    gap: 10px;
}

.manager-avatar {
    width: 38px;
    height: 38px;
    flex: 0 0 38px;
    border-radius: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg,
            #4f46e5,
            #7c3aed);
    color: white;
    font-weight: 800;
    font-size: 12px;
}

.manager-user strong {
    display: block;
    color: var(--text);
    font-size: 11px;
}

.manager-user small {
    display: block;
    margin-top: 2px;
    color: var(--muted);
    font-size: 8px;
}

/* =========================================================
   CONTACT
========================================================= */

.contact-item {
    margin-bottom: 4px;
}

.contact-item:last-child {
    margin-bottom: 0;
}

.contact-label {
    color: var(--muted);
    font-size: 8px;
}

/* =========================================================
   HOTEL
========================================================= */

.hotel-name {
    color: var(--text);
    font-weight: 700;
}

.hotel-location {
    margin-top: 3px;
    color: var(--muted);
    font-size: 8px;
}

.no-hotel {
    color: var(--muted);
    font-style: italic;
}

/* =========================================================
   STATUS
========================================================= */

.status-badge {
    display: inline-flex;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 8px;
    font-weight: 800;
}

.status-active {
    background: #dcfce7;
    color: #166534;
}

.status-inactive {
    background: #fee2e2;
    color: #991b1b;
}

/* =========================================================
   ACTIONS
========================================================= */

.action-buttons {
    display: flex;
    gap: 6px;
}

.action-btn {
    width: 32px;
    height: 32px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    text-decoration: none;
    transition: .2s;
}

.action-btn:hover {
    transform: translateY(-2px);
}

.edit-btn {
    background: #eff6ff;
    color: #2563eb;
}

.delete-btn {
    background: #fef2f2;
    color: #dc2626;
}

/* =========================================================
   EMPTY
========================================================= */

.empty-manager {
    padding: 70px 20px;
    text-align: center;
}

.empty-icon {
    width: 65px;
    height: 65px;
    margin: auto;
    border-radius: 18px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #eef2ff;
    font-size: 28px;
}

.empty-manager h3 {
    margin: 15px 0 5px;
    color: var(--text);
}

.empty-manager p {
    margin: 0 0 17px;
    color: var(--muted);
    font-size: 11px;
}

/* =========================================================
   RESPONSIVE
========================================================= */

@media (max-width: 1100px) {

    .manager-summary {
        grid-template-columns: repeat(2, 1fr);
    }

    .form-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 750px) {

    .manager-page {
        padding: 20px 13px 80px;
    }

    .manager-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .add-manager-btn {
        width: 100%;
        justify-content: center;
        box-sizing: border-box;
    }

    .manager-summary {
        grid-template-columns: 1fr;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .manager-toolbar {
        align-items: stretch;
        flex-direction: column;
    }

    .search-form {
        max-width: none;
    }
}

@media (max-width: 500px) {

    .search-form {
        flex-wrap: wrap;
    }

    .search-input {
        width: 100%;
        flex: 100%;
    }

}
</style>

<section class="manager-page">

    <!-- =====================================================
         HEADER
    ====================================================== -->

    <div class="manager-header">

        <div>

            <div class="manager-label">
                USER MANAGEMENT
            </div>

            <h1>
                Hotel Managers
            </h1>

            <p>
                Manage managers, hotel assignments and account status.
            </p>

        </div>

        <?php if (!$editManager): ?>

        <a href="#manager-form" class="add-manager-btn">
            ＋ Add Manager
        </a>

        <?php endif; ?>

    </div>

    <!-- =====================================================
         ALERTS
    ====================================================== -->

    <?php if ($successMessage): ?>

    <div class="manager-alert alert-success">
        <span>
            ✓ <?= e($successMessage) ?>
        </span>
    </div>

    <?php endif; ?>

    <?php if ($errorMessage): ?>

    <div class="manager-alert alert-error">
        <span>
            ⚠ <?= e($errorMessage) ?>
        </span>
    </div>

    <?php endif; ?>

    <!-- =====================================================
         SUMMARY
    ====================================================== -->

    <div class="manager-summary">

        <div class="summary-card">

            <div class="summary-top">

                <div class="summary-icon summary-blue">
                    👨‍💼
                </div>

            </div>

            <div class="summary-label">
                TOTAL MANAGERS
            </div>

            <div class="summary-value">
                <?= number_format($totalManagers) ?>
            </div>

        </div>

        <div class="summary-card">

            <div class="summary-top">

                <div class="summary-icon summary-green">
                    ✓
                </div>

            </div>

            <div class="summary-label">
                ACTIVE
            </div>

            <div class="summary-value">
                <?= number_format($activeManagers) ?>
            </div>

        </div>

        <div class="summary-card">

            <div class="summary-top">

                <div class="summary-icon summary-orange">
                    🏨
                </div>

            </div>

            <div class="summary-label">
                ASSIGNED HOTELS
            </div>

            <div class="summary-value">
                <?= number_format($assignedHotels) ?>
            </div>

        </div>

        <div class="summary-card">

            <div class="summary-top">

                <div class="summary-icon summary-purple">
                    👤
                </div>

            </div>

            <div class="summary-label">
                UNASSIGNED
            </div>

            <div class="summary-value">
                <?= number_format($unassignedManagers) ?>
            </div>

        </div>

    </div>

    <!-- =====================================================
         CREATE / EDIT FORM
    ====================================================== -->

    <div class="manager-form-card" id="manager-form">

        <div class="manager-form-header">

            <div>

                <h3>
                    <?= $editManager
                        ? "✏️ Edit Manager"
                        : "＋ Create New Manager"
                    ?>
                </h3>

                <small>
                    <?= $editManager
                        ? "Update manager account information"
                        : "Add a new hotel manager account"
                    ?>
                </small>

            </div>

            <?php if ($editManager): ?>

            <a href="managers.php" class="btn-secondary">
                Cancel
            </a>

            <?php endif; ?>

        </div>

        <form method="POST" class="manager-form">

            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <input type="hidden" name="id" value="<?= (int)(
                    $editManager["id"] ?? 0
                ) ?>">

            <div class="form-grid">

                <!-- NAME -->

                <div class="form-group">

                    <label>
                        FULL NAME *
                    </label>

                    <input type="text" name="name" required maxlength="150" value="<?= e(
                            $editManager["name"] ?? ""
                        ) ?>" placeholder="Enter manager name">

                </div>

                <!-- USERNAME -->

                <div class="form-group">

                    <label>
                        USERNAME *
                    </label>

                    <input type="text" name="username" required maxlength="50" value="<?= e(
                            $editManager["username"] ?? ""
                        ) ?>" placeholder="manager01">

                </div>

                <!-- EMAIL -->

                <div class="form-group">

                    <label>
                        EMAIL *
                    </label>

                    <input type="email" name="email" required maxlength="150" value="<?= e(
                            $editManager["email"] ?? ""
                        ) ?>" placeholder="manager@example.com">

                </div>

                <!-- PHONE -->

                <div class="form-group">

                    <label>
                        PHONE
                    </label>

                    <input type="text" name="phone" maxlength="30" value="<?= e(
                            $editManager["phone"] ?? ""
                        ) ?>" placeholder="+855 12 345 678">

                </div>

                <!-- PASSWORD -->

                <div class="form-group">

                    <label>
                        PASSWORD
                        <?= $editManager
                            ? "(Leave blank to keep current)"
                            : "*"
                        ?>
                    </label>

                    <input type="password" name="password" minlength="6" placeholder="<?= $editManager
                            ? "Leave blank to keep password"
                            : "Minimum 6 characters"
                        ?>">

                    <div class="form-help">
                        Password is securely hashed before saving.
                    </div>

                </div>

                <!-- HOTEL -->

                <div class="form-group">

                    <label>
                        ASSIGNED HOTEL
                    </label>

                    <select name="hotel_id">

                        <option value="0">
                            — No Hotel Assigned —
                        </option>

                        <?php foreach (
                            $hotels as $hotel
                        ): ?>

                        <option value="<?= (int)$hotel["id"] ?>" <?= (
                                    (int)(
                                        $editManager["hotel_id"] ?? 0
                                    )
                                    ===
                                    (int)$hotel["id"]
                                )
                                    ? "selected"
                                    : ""
                                ?>>

                            <?= e(
                                    $hotel["name"]
                                ) ?>

                            <?php if (
                                    !empty(
                                        $hotel["location"]
                                    )
                                ): ?>

                            —
                            <?= e(
                                        $hotel["location"]
                                    ) ?>

                            <?php endif; ?>

                        </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <!-- STATUS -->

                <div class="form-group">

                    <label>
                        ACCOUNT STATUS
                    </label>

                    <select name="status">

                        <option value="active" <?= (
                                ($editManager["status"] ?? "active")
                                === "active"
                            )
                                ? "selected"
                                : ""
                            ?>>
                            🟢 Active
                        </option>

                        <option value="inactive" <?= (
                                ($editManager["status"] ?? "")
                                === "inactive"
                            )
                                ? "selected"
                                : ""
                            ?>>
                            🔴 Inactive
                        </option>

                    </select>

                </div>

            </div>

            <div class="form-actions">

                <button type="submit" class="btn-primary">

                    <?= $editManager
                        ? "✓ Update Manager"
                        : "＋ Create Manager"
                    ?>

                </button>

                <?php if ($editManager): ?>

                <a href="managers.php" class="btn-secondary">
                    Cancel
                </a>

                <?php endif; ?>

            </div>

        </form>

    </div>

    <!-- =====================================================
         SEARCH
    ====================================================== -->

    <div class="manager-toolbar">

        <form method="GET" class="search-form">

            <input type="search" name="search" class="search-input" value="<?= e($search) ?>"
                placeholder="Search manager, username, email, phone or hotel...">

            <button type="submit" class="search-btn">
                🔍 Search
            </button>

            <?php if ($search !== ""): ?>

            <a href="managers.php" class="reset-btn">
                Reset
            </a>

            <?php endif; ?>

        </form>

        <div class="manager-count">

            <strong>
                <?= number_format(
                    $totalManagers
                ) ?>
            </strong>

            managers

        </div>

    </div>

    <!-- =====================================================
         TABLE
    ====================================================== -->

    <div class="manager-table-card">

        <div class="table-header">

            <div>

                <h3>
                    Manager Accounts
                </h3>

                <small>
                    All registered hotel managers
                </small>

            </div>

        </div>

        <?php if (
            empty($managers)
        ): ?>

        <div class="empty-manager">

            <div class="empty-icon">
                👨‍💼
            </div>

            <h3>
                No managers found
            </h3>

            <p>

                <?php if ($search !== ""): ?>

                No manager matches
                "<?= e($search) ?>"

                <?php else: ?>

                Create your first manager account.

                <?php endif; ?>

            </p>

            <?php if ($search !== ""): ?>

            <a href="managers.php" class="add-manager-btn">
                View All Managers
            </a>

            <?php endif; ?>

        </div>

        <?php else: ?>

        <div class="table-wrapper">

            <table class="manager-table">

                <thead>

                    <tr>

                        <th>
                            MANAGER
                        </th>

                        <th>
                            CONTACT
                        </th>

                        <th>
                            ASSIGNED HOTEL
                        </th>

                        <th>
                            STATUS
                        </th>

                        <th>
                            CREATED
                        </th>

                        <th>
                            ACTIONS
                        </th>

                    </tr>

                </thead>

                <tbody>

                    <?php foreach (
                        $managers as $manager
                    ): ?>

                    <?php

                        $managerName =
                            trim(
                                (string)(
                                    $manager["name"]
                                    ?? "Manager"
                                )
                            );

                        if ($managerName === "") {
                            $managerName = "Manager";
                        }

                        $initial =
                            strtoupper(
                                substr(
                                    $managerName,
                                    0,
                                    1
                                )
                            );

                        $managerStatus =
                            strtolower(
                                trim(
                                    (string)(
                                        $manager["status"]
                                        ?? "active"
                                    )
                                )
                            );

                        ?>

                    <tr>

                        <!-- MANAGER -->

                        <td>

                            <div class="manager-user">

                                <div class="manager-avatar">
                                    <?= e(
                                            $initial
                                        ) ?>
                                </div>

                                <div>

                                    <strong>
                                        <?= e(
                                                $managerName
                                            ) ?>
                                    </strong>

                                    <small>
                                        @<?= e(
                                                $manager["username"]
                                                ?? "-"
                                            ) ?>
                                    </small>

                                </div>

                            </div>

                        </td>

                        <!-- CONTACT -->

                        <td>

                            <div class="contact-item">

                                📧
                                <?= e(
                                        $manager["email"]
                                        ?? "-"
                                    ) ?>

                            </div>

                            <?php if (
                                    !empty(
                                        $manager["phone"]
                                    )
                                ): ?>

                            <div class="contact-item">

                                <span class="contact-label">
                                    📞
                                </span>

                                <?= e(
                                            $manager["phone"]
                                        ) ?>

                            </div>

                            <?php endif; ?>

                        </td>

                        <!-- HOTEL -->

                        <td>

                            <?php if (
                                    !empty(
                                        $manager["hotel_name"]
                                    )
                                ): ?>

                            <div class="hotel-name">

                                🏨
                                <?= e(
                                            $manager["hotel_name"]
                                        ) ?>

                            </div>

                            <?php if (
                                        !empty(
                                            $manager["hotel_location"]
                                        )
                                    ): ?>

                            <div class="hotel-location">

                                📍
                                <?= e(
                                                $manager["hotel_location"]
                                            ) ?>

                            </div>

                            <?php endif; ?>

                            <?php else: ?>

                            <span class="no-hotel">
                                Not assigned
                            </span>

                            <?php endif; ?>

                        </td>

                        <!-- STATUS -->

                        <td>

                            <span class="status-badge
                                    <?= $managerStatus === "active"
                                        ? "status-active"
                                        : "status-inactive"
                                    ?>">

                                <?= $managerStatus === "active"
                                        ? "● Active"
                                        : "● Inactive"
                                    ?>

                            </span>

                        </td>

                        <!-- CREATED -->

                        <td>

                            <?php if (
                                    !empty(
                                        $manager["created_at"]
                                    )
                                ): ?>

                            <?= e(
                                        date(
                                            "M d, Y",
                                            strtotime(
                                                (string)(
                                                    $manager["created_at"]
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

                            <div class="action-buttons">

                                <a href="managers.php?edit=<?= (int)$manager["id"] ?>#manager-form"
                                    class="action-btn edit-btn" title="Edit Manager">
                                    ✏️
                                </a>

                                <a href="managers.php?delete=<?= (int)$manager["id"] ?>" class="action-btn delete-btn"
                                    title="Delete Manager"
                                    onclick="return confirm('Are you sure you want to delete this manager? This action cannot be undone.');">
                                    🗑️
                                </a>

                            </div>

                        </td>

                    </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

        <?php endif; ?>

    </div>

</section>

<?php

$pageContent = ob_get_clean();

/*
|--------------------------------------------------------------------------
| HEADER + SIDEBAR
|--------------------------------------------------------------------------
*/

require_once dirname(__DIR__)
    . "/includes/header-sidebar.php";
?>