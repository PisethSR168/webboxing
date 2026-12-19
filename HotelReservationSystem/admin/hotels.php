<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTELPRO - HOTEL MANAGEMENT
|--------------------------------------------------------------------------
| File: admin/hotels.php
|--------------------------------------------------------------------------
| FULL CRUD
| CREATE | READ | UPDATE | DELETE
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

function redirectHotels(): never
{
    header("Location: hotels.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| CSRF TOKEN
|--------------------------------------------------------------------------
*/

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] =
        bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];

/*
|--------------------------------------------------------------------------
| FLASH MESSAGE
|--------------------------------------------------------------------------
*/

function flashSuccess(string $message): void
{
    $_SESSION["success"] = $message;
}

function flashError(string $message): void
{
    $_SESSION["error"] = $message;
}

function uploadHotelAsset(array $file, string $folder, string $prefix): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Please select a valid image file.');
    }

    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new RuntimeException('Each image must be 5MB or smaller.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($extensions[$mime])) {
        throw new RuntimeException('Images must be JPG, PNG or WEBP.');
    }

    $directory = dirname(__DIR__) . '/uploads/' . $folder;

    if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
        throw new RuntimeException('Cannot create upload folder: ' . $directory);
    }

    /*
     * XAMPP Apache needs write permission on the destination directory.
     * The actual ownership still has to be set once in macOS Terminal.
     */
    @chmod($directory, 0775);
    clearstatcache(true, $directory);

    if (!is_writable($directory)) {
        throw new RuntimeException(
            'Upload folder is not writable: ' . $directory
        );
    }

    $filename = $prefix . '_' . bin2hex(random_bytes(10)) . '.' . $extensions[$mime];

    if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $filename)) {
        throw new RuntimeException(
            'Unable to save uploaded image in: ' . $directory
        );
    }

    return $filename;
}

/*
|--------------------------------------------------------------------------
| DELETE
|--------------------------------------------------------------------------
*/

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    ($_POST["action"] ?? "") === "delete"
) {

    $token = (string)(
        $_POST["csrf_token"] ?? ""
    );

    if (
        !hash_equals(
            $_SESSION["csrf_token"] ?? "",
            $token
        )
    ) {
        flashError("Invalid security token.");
        redirectHotels();
    }

    $id = (int)(
        $_POST["id"] ?? 0
    );

    if ($id <= 0) {
        flashError("Invalid hotel ID.");
        redirectHotels();
    }

    try {

        /*
        |--------------------------------------------------------------------------
        | CHECK ROOMS
        |--------------------------------------------------------------------------
        */

        $check = $pdo->prepare("
            SELECT COUNT(*)
            FROM rooms
            WHERE hotel_id = ?
        ");

        $check->execute([$id]);

        $roomCount = (int)$check->fetchColumn();

        if ($roomCount > 0) {

            flashError(
                "Cannot delete this hotel because it has "
                . $roomCount
                . " room(s). Please remove or move the rooms first."
            );

            redirectHotels();
        }

        /*
        |--------------------------------------------------------------------------
        | DELETE HOTEL
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            DELETE FROM hotels
            WHERE id = ?
        ");

        $stmt->execute([$id]);

        if ($stmt->rowCount() > 0) {

            flashSuccess(
                "Hotel deleted successfully."
            );

        } else {

            flashError(
                "Hotel not found."
            );
        }

    } catch (Throwable $e) {

        flashError(
            "Unable to delete hotel."
        );
    }

    redirectHotels();
}

/*
|--------------------------------------------------------------------------
| DELETE HOTEL LOGO ONLY (keep the hotel record)
|--------------------------------------------------------------------------
*/
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_logo"])) {
    $token = (string)($_POST["csrf_token"] ?? "");
    if (!hash_equals($_SESSION["csrf_token"] ?? "", $token)) { flashError("Invalid security token."); redirectHotels(); }
    $id = (int)($_POST["id"] ?? 0);
    if ($id > 0) {
        try {
            $q = $pdo->prepare("SELECT image FROM hotels WHERE id = ? LIMIT 1"); $q->execute([$id]);
            $oldLogo = (string)($q->fetchColumn() ?: "");
            $q = $pdo->prepare("UPDATE hotels SET image = '' WHERE id = ?"); $q->execute([$id]);
            if ($oldLogo !== "" && basename($oldLogo) === $oldLogo) { $path = dirname(__DIR__) . "/uploads/hotels/" . $oldLogo; if (is_file($path)) @unlink($path); }
            flashSuccess("Hotel logo deleted successfully.");
        } catch (Throwable $e) { flashError("Unable to delete hotel logo."); }
    } else { flashError("Invalid hotel ID."); }
    redirectHotels();
}

/*
|--------------------------------------------------------------------------
| CREATE / UPDATE
|--------------------------------------------------------------------------
*/

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    (
        ($_POST["action"] ?? "") === "save"
    )
) {

    $token = (string)(
        $_POST["csrf_token"] ?? ""
    );

    if (
        !hash_equals(
            $_SESSION["csrf_token"] ?? "",
            $token
        )
    ) {
        flashError("Invalid security token.");
        redirectHotels();
    }

    $id = (int)(
        $_POST["id"] ?? 0
    );

    $name = trim(
        (string)(
            $_POST["name"] ?? ""
        )
    );

    $address = trim(
        (string)(
            $_POST["address"] ?? ""
        )
    );

    $phone = trim(
        (string)(
            $_POST["phone"] ?? ""
        )
    );

    $email = trim(
        (string)(
            $_POST["email"] ?? ""
        )
    );

    /* New Hotel: create its Manager and Staff at the same time. */
    $managerName = trim((string)($_POST["manager_name"] ?? ""));
    $managerEmail = trim((string)($_POST["manager_email"] ?? ""));
    $managerPassword = (string)($_POST["manager_password"] ?? "");

    $staffName = trim((string)($_POST["staff_name"] ?? ""));
    $staffEmail = trim((string)($_POST["staff_email"] ?? ""));
    $staffPassword = (string)($_POST["staff_password"] ?? "");

    $newRooms = $_POST['rooms'] ?? [];
    if (!is_array($newRooms)) $newRooms = [];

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

    $errors = [];

    if ($name === "") {
        $errors[] =
            "Hotel name is required.";
    }

    if (mb_strlen($name) > 150) {
        $errors[] =
            "Hotel name is too long.";
    }

    if (
        $email !== "" &&
        !filter_var(
            $email,
            FILTER_VALIDATE_EMAIL
        )
    ) {
        $errors[] =
            "Invalid email address.";
    }

    if (
        !in_array(
            $status,
            ["active", "inactive"],
            true
        )
    ) {
        $errors[] =
            "Invalid hotel status.";
    }

    if ($id <= 0) {
        if ($managerName === "" || !filter_var($managerEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Manager name and valid email are required.";
        }

        if (strlen($managerPassword) < 6) {
            $errors[] = "Manager password must be at least 6 characters.";
        }

        if ($staffName === "" || !filter_var($staffEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Staff name and valid email are required.";
        }

        if (strlen($staffPassword) < 6) {
            $errors[] = "Staff password must be at least 6 characters.";
        }

        if ($managerEmail !== "" && $managerEmail === $staffEmail) {
            $errors[] = "Manager and Staff must use different emails.";
        }

        if (count($newRooms) < 1 || count($newRooms) > 20) $errors[] = "Add between 1 and 20 rooms.";
        $seenRoomNumbers = [];
        foreach ($newRooms as $index => $room) {
            $roomNumber = trim((string)($room['number'] ?? ''));
            $roomPrice = (float)($room['price'] ?? -1);
            if ($roomNumber === '' || $roomPrice < 0) $errors[] = "Every room needs a room number and valid price.";
            if (mb_strlen((string)($room['description'] ?? '')) > 10000) $errors[] = 'Room description must be within 10000 characters.';
            if (isset($seenRoomNumbers[strtolower($roomNumber)])) $errors[] = "Room numbers cannot be duplicated.";
            $seenRoomNumbers[strtolower($roomNumber)] = true;
            if (($_FILES['room_images']['error'][$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) $errors[] = "Every room needs an image.";
        }
    }

    if (!empty($errors)) {

        flashError(
            implode(" ", $errors)
        );

        redirectHotels();
    }

    try {

        /*
        |--------------------------------------------------------------------------
        | UPDATE
        |--------------------------------------------------------------------------
        */

        if ($id > 0) {

            /*
            | Check hotel
            */

            $check = $pdo->prepare("
                SELECT id
                FROM hotels
                WHERE id = ?
            ");

            $check->execute([$id]);

            if (!$check->fetch()) {

                flashError(
                    "Hotel not found."
                );

                redirectHotels();
            }

            /*
            | Duplicate name
            */

            $duplicate = $pdo->prepare("
                SELECT COUNT(*)
                FROM hotels
                WHERE LOWER(name) = LOWER(?)
                AND id != ?
            ");

            $duplicate->execute([
                $name,
                $id
            ]);

            if (
                (int)$duplicate->fetchColumn() > 0
            ) {

                flashError(
                    "Another hotel already uses this name."
                );

                redirectHotels();
            }

            /*
            | Update
            */

            $logoSql = '';
            $logoParams = [];
            $oldLogoStmt = $pdo->prepare("SELECT image FROM hotels WHERE id = ? LIMIT 1");
            $oldLogoStmt->execute([$id]);
            $oldLogo = (string)($oldLogoStmt->fetchColumn() ?: '');
            $newLogo = null;
            if (isset($_FILES['hotel_logo']) && ($_FILES['hotel_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $newLogo = uploadHotelAsset($_FILES['hotel_logo'], 'hotels', 'hotel');
                $logoSql = ', image = ?';
                $logoParams[] = $newLogo;
            }
            $stmt = $pdo->prepare("
                UPDATE hotels SET name = ?, address = ?, phone = ?, email = ?, status = ? $logoSql WHERE id = ?
            ");
            $stmt->execute(array_merge([$name, $address, $phone, $email, $status], $logoParams, [$id]));
            if ($newLogo && $oldLogo && basename($oldLogo) === $oldLogo) {
                $oldPath = dirname(__DIR__) . '/uploads/hotels/' . $oldLogo;
                if (is_file($oldPath)) @unlink($oldPath);
            }

            flashSuccess(
                "Hotel updated successfully."
            );

        }

        /*
        |--------------------------------------------------------------------------
        | CREATE
        |--------------------------------------------------------------------------
        */

        else {

            /*
            | Duplicate name
            */

            $duplicate = $pdo->prepare("
                SELECT COUNT(*)
                FROM hotels
                WHERE LOWER(name) = LOWER(?)
            ");

            $duplicate->execute([
                $name
            ]);

            if (
                (int)$duplicate->fetchColumn() > 0
            ) {

                flashError(
                    "A hotel with this name already exists."
                );

                redirectHotels();
            }

            /*
            | Insert
            */

            $pdo->beginTransaction();

            $hotelLogo = uploadHotelAsset(
                $_FILES['hotel_logo'] ?? [],
                'hotels',
                'hotel'
            );

            $stmt = $pdo->prepare("
                INSERT INTO hotels
                (
                    name,
                    address,
                    phone,
                    email,
                    image,
                    status
                )
                VALUES
                (
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?
                )
            ");

            $stmt->execute([
                $name,
                $address,
                $phone,
                $email,
                $hotelLogo,
                $status
            ]);

            $hotelId = (int)$pdo->lastInsertId();

            /* Supports both password and password_hash databases. */
            $userColumns = $pdo->query("SHOW COLUMNS FROM users")
                ->fetchAll(PDO::FETCH_COLUMN);

            $passwordColumn = in_array("password_hash", $userColumns, true)
                ? "password_hash"
                : "password";

            $emailCheck = $pdo->prepare(
                "SELECT COUNT(*) FROM users WHERE email IN (?, ?)"
            );

            $emailCheck->execute([
                $managerEmail,
                $staffEmail
            ]);

            if ((int)$emailCheck->fetchColumn() > 0) {
                throw new RuntimeException(
                    "Manager or Staff email already exists."
                );
            }

            $createUser = $pdo->prepare(
                "INSERT INTO users
                    (name, email, `$passwordColumn`, role, hotel_id, status)
                 VALUES (?, ?, ?, ?, ?, 'active')"
            );

            $createUser->execute([
                $managerName,
                $managerEmail,
                password_hash($managerPassword, PASSWORD_DEFAULT),
                "manager",
                $hotelId
            ]);

            $createRoom = $pdo->prepare(
                "INSERT INTO rooms
                    (hotel_id, room_number, room_type, price, capacity, status, image, description)
                 VALUES (?, ?, ?, ?, ?, 'available', ?, ?)"
            );

            foreach ($newRooms as $index => $room) {
                $roomFile = [
                    'name' => $_FILES['room_images']['name'][$index] ?? '',
                    'type' => $_FILES['room_images']['type'][$index] ?? '',
                    'tmp_name' => $_FILES['room_images']['tmp_name'][$index] ?? '',
                    'error' => $_FILES['room_images']['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                    'size' => $_FILES['room_images']['size'][$index] ?? 0,
                ];
                $roomImage = uploadHotelAsset($roomFile, 'rooms', 'room');
                $createRoom->execute([
                    $hotelId,
                    trim((string)($room['number'] ?? '')),
                    trim((string)($room['type'] ?? 'Standard')),
                    (float)($room['price'] ?? 0),
                    max(1, (int)($room['capacity'] ?? 1)),
                    $roomImage,
                    trim((string)($room['description'] ?? ''))
                ]);
            }

            $createUser->execute([
                $staffName,
                $staffEmail,
                password_hash($staffPassword, PASSWORD_DEFAULT),
                "staff",
                $hotelId
            ]);

            $pdo->commit();

            flashSuccess(
                "Hotel, Manager, Staff and " . count($newRooms) . " room(s) created successfully."
            );
        }

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        /*
         * Keep the original exception in the Apache/PHP error log.  The old
         * code discarded it, which made a missing column or duplicate email
         * look like the same generic error.
         */
        error_log('Admin hotel create/update failed: ' . $e->getMessage());

        /* Local XAMPP message: lets the administrator fix the real issue. */
        flashError('Save failed: ' . $e->getMessage());
    }

    redirectHotels();
}

/*
|--------------------------------------------------------------------------
| EDIT HOTEL
|--------------------------------------------------------------------------
*/

$editHotel = null;

if (
    isset($_GET["edit"]) &&
    ctype_digit(
        (string)$_GET["edit"]
    )
) {

    $editId = (int)$_GET["edit"];

    $stmt = $pdo->prepare("
        SELECT *
        FROM hotels
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $editId
    ]);

    $editHotel =
        $stmt->fetch(
            PDO::FETCH_ASSOC
        );

    if (!$editHotel) {

        flashError(
            "Hotel not found."
        );

        redirectHotels();
    }
}

/*
|--------------------------------------------------------------------------
| VIEW HOTEL
|--------------------------------------------------------------------------
*/

$viewHotel = null;
$viewRooms = [];

if (
    isset($_GET["view"]) &&
    ctype_digit(
        (string)$_GET["view"]
    )
) {

    $viewId = (int)$_GET["view"];

    $stmt = $pdo->prepare("
        SELECT
            h.*,
            COUNT(r.id) AS room_count
        FROM hotels h
        LEFT JOIN rooms r
            ON r.hotel_id = h.id
        WHERE h.id = ?
        GROUP BY h.id
        LIMIT 1
    ");

    $stmt->execute([
        $viewId
    ]);

    $viewHotel =
        $stmt->fetch(
            PDO::FETCH_ASSOC
        );

    if ($viewHotel) {
        $roomStmt = $pdo->prepare(
            "SELECT id, room_number, room_type, capacity, price, status
             FROM rooms
             WHERE hotel_id = ?
             ORDER BY room_number ASC"
        );

        $roomStmt->execute([$viewId]);
        $viewRooms = $roomStmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

/*
|--------------------------------------------------------------------------
| SEARCH + FILTER
|--------------------------------------------------------------------------
*/

$search = trim(
    (string)(
        $_GET["search"] ?? ""
    )
);

$statusFilter = strtolower(
    trim(
        (string)(
            $_GET["status"] ?? ""
        )
    )
);

$allowedStatuses = [
    "",
    "active",
    "inactive"
];

if (
    !in_array(
        $statusFilter,
        $allowedStatuses,
        true
    )
) {
    $statusFilter = "";
}

/*
|--------------------------------------------------------------------------
| PAGINATION
|--------------------------------------------------------------------------
*/

$page = max(
    1,
    (int)(
        $_GET["page"] ?? 1
    )
);

$perPage = 10;

$where = [];

$params = [];

/*
|--------------------------------------------------------------------------
| SEARCH SQL
|--------------------------------------------------------------------------
*/

if ($search !== "") {

    $where[] = "
        (
            h.name LIKE ?
            OR h.address LIKE ?
            OR h.phone LIKE ?
            OR h.email LIKE ?
        )
    ";

    $keyword =
        "%" . $search . "%";

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

/*
|--------------------------------------------------------------------------
| STATUS FILTER
|--------------------------------------------------------------------------
*/

if ($statusFilter !== "") {

    $where[] =
        "LOWER(h.status) = ?";

    $params[] =
        $statusFilter;
}

$whereSql = "";

if (!empty($where)) {

    $whereSql =
        "WHERE " .
        implode(
            " AND ",
            $where
        );
}

/*
|--------------------------------------------------------------------------
| TOTAL COUNT
|--------------------------------------------------------------------------
*/

$countSql = "
    SELECT COUNT(*)
    FROM hotels h
    $whereSql
";

$stmt = $pdo->prepare(
    $countSql
);

$stmt->execute(
    $params
);

$totalHotelsFound =
    (int)$stmt->fetchColumn();

$totalPages =
    max(
        1,
        (int)ceil(
            $totalHotelsFound /
            $perPage
        )
    );

if ($page > $totalPages) {
    $page = $totalPages;
}

$offset =
    ($page - 1) *
    $perPage;

/*
|--------------------------------------------------------------------------
| HOTEL LIST
|--------------------------------------------------------------------------
*/

$listSql = "
    SELECT
        h.id,
        h.name,
        h.address,
        h.phone,
        h.email,
        h.status,
        COUNT(r.id) AS room_count
    FROM hotels h
    LEFT JOIN rooms r
        ON r.hotel_id = h.id
    $whereSql
    GROUP BY h.id
    ORDER BY h.id DESC
    LIMIT $perPage
    OFFSET $offset
";

$stmt = $pdo->prepare(
    $listSql
);

$stmt->execute(
    $params
);

$hotels =
    $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

/*
|--------------------------------------------------------------------------
| STATISTICS
|--------------------------------------------------------------------------
*/

$totalHotels =
    (int)$pdo->query("
        SELECT COUNT(*)
        FROM hotels
    ")->fetchColumn();

$activeHotels =
    (int)$pdo->query("
        SELECT COUNT(*)
        FROM hotels
        WHERE LOWER(status) = 'active'
    ")->fetchColumn();

$inactiveHotels =
    (int)$pdo->query("
        SELECT COUNT(*)
        FROM hotels
        WHERE LOWER(status) = 'inactive'
    ")->fetchColumn();

$totalRooms =
    (int)$pdo->query("
        SELECT COUNT(*)
        FROM rooms
    ")->fetchColumn();

/*
|--------------------------------------------------------------------------
| FORM MODE
|--------------------------------------------------------------------------
*/

$isEdit =
    is_array($editHotel);

$formTitle =
    $isEdit
        ? "Edit Hotel"
        : "Add New Hotel";

$formButton =
    $isEdit
        ? "Update Hotel"
        : "Create Hotel";

$formIcon =
    $isEdit
        ? "✏️"
        : "＋";

ob_start();
?>

<style>
/* =========================================================
   HOTEL MANAGEMENT
========================================================= */

.hotels-page {
    padding: 28px clamp(15px, 3vw, 35px) 45px;
}

/* =========================================================
   HEADER
========================================================= */

.page-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 24px;
}

.page-heading h1 {
    margin: 0;
    color: var(--text);
    font-size: 28px;
    font-weight: 850;
    letter-spacing: -.7px;
}

.page-heading p {
    margin: 6px 0 0;
    color: var(--muted);
    font-size: 12px;
}

.add-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 11px 17px;
    border: 0;
    border-radius: 11px;
    background: var(--primary);
    color: #fff;
    text-decoration: none;
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
    box-shadow: 0 8px 20px rgba(79, 70, 229, .20);
    transition: .2s;
}

.add-btn:hover {
    transform: translateY(-2px);
}

/* =========================================================
   ALERT
========================================================= */

.alert {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 13px 16px;
    border-radius: 12px;
    margin-bottom: 18px;
    font-size: 11px;
    font-weight: 700;
}

.alert.success {
    color: #166534;
    background: #dcfce7;
    border: 1px solid #bbf7d0;
}

.alert.error {
    color: #991b1b;
    background: #fee2e2;
    border: 1px solid #fecaca;
}

.alert-close {
    border: 0;
    background: transparent;
    cursor: pointer;
    font-size: 16px;
}

/* =========================================================
   STATISTICS
========================================================= */

.hotel-stats {
    display: grid;
    grid-template-columns:
        repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 20px;
}

.hotel-stat {
    padding: 18px;
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 16px;
    box-shadow: var(--shadow);
    transition: .2s;
}

.hotel-stat:hover {
    transform: translateY(-3px);
}

.hotel-stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.hotel-stat-icon {
    width: 43px;
    height: 43px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    background: #eef2ff;
    font-size: 20px;
}

.hotel-stat-number {
    margin-top: 14px;
    color: var(--text);
    font-size: 25px;
    font-weight: 850;
}

.hotel-stat-label {
    margin-top: 4px;
    color: var(--muted);
    font-size: 10px;
    font-weight: 700;
}

/* =========================================================
   CARD
========================================================= */

.hotel-card {
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 16px;
    box-shadow: var(--shadow);
    overflow: hidden;
    margin-bottom: 20px;
}

.hotel-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 18px 20px;
    border-bottom: 1px solid var(--border);
}

.hotel-card-header h3 {
    margin: 0;
    color: var(--text);
    font-size: 14px;
}

.hotel-card-header small {
    display: block;
    margin-top: 4px;
    color: var(--muted);
    font-size: 9px;
}

/* =========================================================
   FORM
========================================================= */

.hotel-form {
    padding: 20px;
}

.form-grid {
    display: grid;
    grid-template-columns:
        repeat(2, minmax(0, 1fr));
    gap: 17px;
}

.form-group label {
    display: block;
    margin-bottom: 7px;
    color: var(--text);
    font-size: 10px;
    font-weight: 800;
}

.form-group input,
.form-group select {
    width: 100%;
    box-sizing: border-box;
    padding: 12px 13px;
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
    box-shadow:
        0 0 0 3px rgba(99, 102, 241, .10);
}

.form-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 20px;
}

.btn-primary {
    border: 0;
    border-radius: 10px;
    padding: 11px 17px;
    background: var(--primary);
    color: white;
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
}

.btn-secondary {
    display: inline-flex;
    align-items: center;
    padding: 11px 17px;
    border-radius: 10px;
    background: #f1f5f9;
    color: #475569;
    text-decoration: none;
    font-size: 11px;
    font-weight: 800;
}

.dark .btn-secondary {
    background: #1e293b;
    color: #cbd5e1;
}

/* =========================================================
   SEARCH
========================================================= */

.filter-area {
    padding: 16px 20px;
}

.filter-form {
    display: grid;
    grid-template-columns:
        1fr 160px auto auto;
    gap: 10px;
}

.filter-form input,
.filter-form select {
    width: 100%;
    box-sizing: border-box;
    padding: 11px 13px;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--card);
    color: var(--text);
    outline: none;
    font-size: 10px;
}

.filter-form button {
    border: 0;
    border-radius: 10px;
    padding: 0 18px;
    background: var(--primary);
    color: white;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
}

.reset-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 0 16px;
    border-radius: 10px;
    background: #f1f5f9;
    color: #475569;
    text-decoration: none;
    font-size: 10px;
    font-weight: 800;
}

.dark .reset-btn {
    background: #1e293b;
    color: #cbd5e1;
}

/* =========================================================
   TABLE
========================================================= */

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.hotel-table {
    width: 100%;
    min-width: 900px;
    border-collapse: collapse;
}

.hotel-table th {
    padding: 12px 18px;
    background: rgba(100, 116, 139, .04);
    border-bottom: 1px solid var(--border);
    color: var(--muted);
    text-align: left;
    font-size: 9px;
    font-weight: 850;
    text-transform: uppercase;
    letter-spacing: .4px;
}

.hotel-table td {
    padding: 14px 18px;
    border-bottom: 1px solid var(--border);
    color: var(--text2);
    font-size: 10px;
}

.hotel-table tbody tr {
    transition: .15s;
}

.hotel-table tbody tr:hover {
    background: rgba(99, 102, 241, .035);
}

.hotel-name {
    display: flex;
    align-items: center;
    gap: 10px;
}

.hotel-avatar {
    width: 36px;
    height: 36px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    background: #eef2ff;
    color: var(--primary);
    font-size: 15px;
}

.hotel-name strong {
    display: block;
    color: var(--text);
    font-size: 11px;
}

.hotel-name small {
    display: block;
    margin-top: 3px;
    color: var(--muted);
    font-size: 8px;
}

.hotel-status {
    display: inline-flex;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 8px;
    font-weight: 850;
    text-transform: capitalize;
}

.hotel-status.active {
    color: #166534;
    background: #dcfce7;
}

.hotel-status.inactive {
    color: #991b1b;
    background: #fee2e2;
}

.action-group {
    display: flex;
    align-items: center;
    gap: 6px;
}

.action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border-radius: 9px;
    border: 1px solid var(--border);
    background: var(--card);
    color: var(--text2);
    text-decoration: none;
    cursor: pointer;
    font-size: 13px;
    transition: .15s;
}

.action-btn:hover {
    background: #eef2ff;
    color: var(--primary);
    border-color: #c7d2fe;
}

.action-btn.delete:hover {
    background: #fee2e2;
    color: #dc2626;
    border-color: #fecaca;
}

.delete-form {
    margin: 0;
}

/* =========================================================
   EMPTY
========================================================= */

.empty-state {
    padding: 55px 20px;
    text-align: center;
    color: var(--muted);
}

.empty-icon {
    font-size: 35px;
    margin-bottom: 10px;
}

.empty-state strong {
    display: block;
    color: var(--text);
    font-size: 13px;
}

.empty-state p {
    margin: 5px 0 0;
    font-size: 10px;
}

/* =========================================================
   PAGINATION
========================================================= */

.pagination {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 15px 20px;
    gap: 15px;
}

.pagination-info {
    color: var(--muted);
    font-size: 9px;
}

.pagination-links {
    display: flex;
    gap: 5px;
}

.pagination-links a,
.pagination-links span {
    min-width: 30px;
    height: 30px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    text-decoration: none;
    color: var(--text2);
    border: 1px solid var(--border);
    font-size: 9px;
    font-weight: 800;
}

.pagination-links a:hover {
    color: var(--primary);
    border-color: #c7d2fe;
}

.pagination-links .current {
    color: white;
    background: var(--primary);
    border-color: var(--primary);
}

/* =========================================================
   MODAL
========================================================= */

.modal-overlay {
    position: fixed;
    inset: 0;
    z-index: 9999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(15, 23, 42, .55);
    backdrop-filter: blur(5px);
}

.modal {
    width: min(500px, 100%);
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 18px;
    box-shadow: 0 25px 70px rgba(0, 0, 0, .2);
    overflow: hidden;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 18px 20px;
    border-bottom: 1px solid var(--border);
}

.modal-header h3 {
    margin: 0;
    color: var(--text);
    font-size: 14px;
}

.modal-close {
    border: 0;
    background: transparent;
    color: var(--muted);
    cursor: pointer;
    font-size: 20px;
}

.modal-body {
    padding: 20px;
}

.detail-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 12px 0;
    border-bottom: 1px solid var(--border);
}

.detail-row:last-child {
    border-bottom: 0;
}

.detail-row span {
    color: var(--muted);
    font-size: 10px;
}

.detail-row strong {
    color: var(--text);
    font-size: 11px;
    text-align: right;
}

.modal-room-section {
    margin-top: 20px;
    padding-top: 18px;
    border-top: 1px solid var(--border);
}

.modal-room-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 12px;
}

.modal-room-heading h4 {
    margin: 0;
    font-size: 13px;
}

.modal-room-heading a {
    padding: 7px 10px;
    border-radius: 8px;
    background: #eef2ff;
    color: #4338ca;
    font-size: 10px;
    font-weight: 800;
    text-decoration: none;
}

.modal-rooms {
    display: grid;
    gap: 9px;
}

.modal-room {
    display: grid;
    grid-template-columns: 38px minmax(0, 1fr) auto;
    align-items: center;
    gap: 10px;
    padding: 10px;
    border: 1px solid var(--border);
    border-radius: 11px;
    background: var(--bg);
}

.modal-room-number {
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    border-radius: 10px;
    background: linear-gradient(135deg, #6366f1, #8b5cf6);
    color: #fff;
    font-size: 11px;
    font-weight: 850;
}

.modal-room b,
.modal-room small {
    display: block;
}

.modal-room b {
    font-size: 11px;
}

.modal-room small {
    margin-top: 3px;
    color: var(--muted);
    font-size: 9px;
}

.modal-room-price {
    color: var(--text);
    font-size: 11px;
    font-weight: 850;
    text-align: right;
}

.modal-room-price span {
    display: block;
    margin-top: 3px;
    font-size: 9px;
    font-weight: 800;
}

.modal-room-price .available { color: #047857; }
.modal-room-price .booked,
.modal-room-price .occupied { color: #1d4ed8; }
.modal-room-price .maintenance { color: #b91c1c; }
.modal-room-empty {
    margin: 0;
    padding: 17px;
    border: 1px dashed var(--border);
    border-radius: 10px;
    color: var(--muted);
    font-size: 11px;
    text-align: center;
}

/* =========================================================
   RESPONSIVE
========================================================= */

@media(max-width:1100px) {

    .hotel-stats {
        grid-template-columns:
            repeat(2, minmax(0, 1fr));
    }

    .filter-form {
        grid-template-columns:
            1fr 150px;
    }

    .filter-form button,
    .reset-btn {
        min-height: 38px;
    }
}

@media(max-width:700px) {

    .hotels-page {
        padding: 20px 13px 80px;
    }

    .page-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .add-btn {
        width: 100%;
        justify-content: center;
    }

    .hotel-stats {
        grid-template-columns: 1fr;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .filter-form {
        grid-template-columns: 1fr;
    }

    .filter-form button,
    .reset-btn {
        min-height: 40px;
    }

    .pagination {
        flex-direction: column;
        align-items: flex-start;
    }
}
</style>

<div class="hotels-page">

    <!-- =====================================================
         HEADER
    ====================================================== -->

    <div class="page-heading">

        <div>

            <h1>
                Hotels Management
            </h1>

            <p>
                Manage all hotels, locations, contacts and status.
            </p>

        </div>

        <a href="hotels.php#hotel-form" class="add-btn">
            ＋ Add Hotel
        </a>

    </div>

    <!-- =====================================================
         ALERT
    ====================================================== -->

    <?php if (!empty($_SESSION["success"])): ?>

    <div class="alert success">

        <span>
            ✅ <?= e($_SESSION["success"]) ?>
        </span>

        <button class="alert-close" onclick="this.parentElement.remove()">
            ×
        </button>

    </div>

    <?php unset($_SESSION["success"]); ?>

    <?php endif; ?>


    <?php if (!empty($_SESSION["error"])): ?>

    <div class="alert error">

        <span>
            ⚠️ <?= e($_SESSION["error"]) ?>
        </span>

        <button class="alert-close" onclick="this.parentElement.remove()">
            ×
        </button>

    </div>

    <?php unset($_SESSION["error"]); ?>

    <?php endif; ?>


    <!-- =====================================================
         STATISTICS
    ====================================================== -->

    <div class="hotel-stats">

        <div class="hotel-stat">

            <div class="hotel-stat-top">

                <div class="hotel-stat-icon">
                    🏨
                </div>

            </div>

            <div class="hotel-stat-number">
                <?= number_format($totalHotels) ?>
            </div>

            <div class="hotel-stat-label">
                TOTAL HOTELS
            </div>

        </div>


        <div class="hotel-stat">

            <div class="hotel-stat-top">

                <div class="hotel-stat-icon">
                    🟢
                </div>

            </div>

            <div class="hotel-stat-number">
                <?= number_format($activeHotels) ?>
            </div>

            <div class="hotel-stat-label">
                ACTIVE HOTELS
            </div>

        </div>


        <div class="hotel-stat">

            <div class="hotel-stat-top">

                <div class="hotel-stat-icon">
                    🔴
                </div>

            </div>

            <div class="hotel-stat-number">
                <?= number_format($inactiveHotels) ?>
            </div>

            <div class="hotel-stat-label">
                INACTIVE HOTELS
            </div>

        </div>


        <div class="hotel-stat">

            <div class="hotel-stat-top">

                <div class="hotel-stat-icon">
                    🛏️
                </div>

            </div>

            <div class="hotel-stat-number">
                <?= number_format($totalRooms) ?>
            </div>

            <div class="hotel-stat-label">
                TOTAL ROOMS
            </div>

        </div>

    </div>


    <!-- =====================================================
         CREATE / UPDATE FORM
    ====================================================== -->

    <div class="hotel-card" id="hotel-form">

        <div class="hotel-card-header">

            <div>

                <h3>
                    <?= $formIcon ?>
                    <?= e($formTitle) ?>
                </h3>

                <small>
                    Enter hotel information below.
                </small>

            </div>

            <?php if ($isEdit): ?>

            <a href="hotels.php" class="btn-secondary">
                Cancel Edit
            </a>

            <?php endif; ?>

        </div>


        <form method="POST" class="hotel-form" enctype="multipart/form-data">

            <input type="hidden" name="action" value="save">

            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <input type="hidden" name="id" value="<?= (int)($editHotel["id"] ?? 0) ?>">


            <div class="form-grid">

                <!-- NAME -->

                <div class="form-group">

                    <label>
                        Hotel Name *
                    </label>

                    <input type="text" name="name" maxlength="150" required placeholder="Enter hotel name" value="<?= e(
                            $editHotel["name"] ?? ""
                        ) ?>">

                </div>


                <!-- LOCATION -->

                <div class="form-group">

                    <label>
                        Location
                    </label>

                    <input type="text" name="address" placeholder="National Road 6, Siem Reap" value="<?= e(
                            $editHotel["address"] ?? ""
                        ) ?>">

                </div>


                <!-- PHONE -->

                <div class="form-group">

                    <label>
                        Phone
                    </label>

                    <input type="text" name="phone" placeholder="+855 12 345 678" value="<?= e(
                            $editHotel["phone"] ?? ""
                        ) ?>">

                </div>


                <!-- EMAIL -->

                <div class="form-group">

                    <label>
                        Email
                    </label>

                    <input type="email" name="email" placeholder="hotel@example.com" value="<?= e(
                            $editHotel["email"] ?? ""
                        ) ?>">

                </div>


                <!-- STATUS -->

                <div class="form-group">

                    <label>
                        Status
                    </label>

                    <?php
                    $selectedStatus =
                        strtolower(
                            (string)(
                                $editHotel["status"]
                                ?? "active"
                            )
                        );
                    ?>

                    <select name="status">

                        <option value="active" <?= $selectedStatus === "active"
                                ? "selected"
                                : ""
                            ?>>
                            🟢 Active
                        </option>

                        <option value="inactive" <?= $selectedStatus === "inactive"
                                ? "selected"
                                : ""
                            ?>>
                            🔴 Inactive
                        </option>

                    </select>

                </div>

            </div>


            <div class="form-group">
                <label>Hotel Logo (JPG, PNG, WEBP · max 5MB)</label>
                <?php if ($isEdit && !empty($editHotel['image'])): ?><div style="margin:8px 0"><img src="../uploads/hotels/<?= e(rawurlencode(basename((string)$editHotel['image']))) ?>" alt="Current hotel logo" style="width:110px;height:90px;object-fit:contain;border:1px solid #e2e8f0;border-radius:12px;padding:6px"></div><?php endif; ?>
                <input type="file" name="hotel_logo" accept="image/jpeg,image/png,image/webp" <?= $isEdit ? '' : 'required' ?>>
                <?php if ($isEdit): ?><small>Choose a new file to replace the current logo. Leave empty to keep it.</small><?php endif; ?>
                <?php if ($isEdit && !empty($editHotel['image'])): ?><button type="submit" name="delete_logo" value="1" formnovalidate onclick="return confirm('Delete this hotel logo?')" style="margin-top:8px;background:#fee2e2;color:#b91c1c;border:0;border-radius:8px;padding:9px 12px;cursor:pointer">Delete Logo</button><?php endif; ?>
            </div>
            <script>
            (() => {
                const input = document.querySelector('input[name="hotel_logo"]');
                if (!input) return;
                input.addEventListener('change', () => {
                    const file = input.files && input.files[0];
                    if (!file) return;
                    if (!/^image\\/(jpeg|png|webp)$/.test(file.type)) {
                        alert('Please choose a JPG, PNG or WEBP image.');
                        input.value = '';
                        return;
                    }
                    let preview = document.getElementById('hotelLogoPreview');
                    if (!preview) {
                        preview = document.createElement('img');
                        preview.id = 'hotelLogoPreview';
                        preview.alt = 'Selected hotel logo preview';
                        preview.style.cssText = 'width:110px;height:90px;object-fit:contain;border:1px solid #e2e8f0;border-radius:12px;padding:6px;margin:8px 0';
                        input.parentNode.insertBefore(preview, input);
                    }
                    preview.src = URL.createObjectURL(file);
                });
            })();
            </script>
            <?php if (!$isEdit): ?>

            <div class="form-group" style="grid-column:1/-1">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:12px">
                    <div><label style="margin:0">Rooms and Images *</label><small style="display:block;margin-top:5px;color:#64748b">Add every room with its own detail and image.</small></div>
                    <button type="button" class="save-btn" id="addRoomCard">＋ Add Room</button>
                </div>
                <div id="roomCards" style="display:grid;gap:14px;margin-top:16px"></div>
            </div>

            <div class="form-group">
                <label>Manager Name *</label>
                <input type="text" name="manager_name" required placeholder="Manager full name">
            </div>

            <div class="form-group">
                <label>Manager Email *</label>
                <input type="email" name="manager_email" required placeholder="manager@hotel.com">
            </div>

            <div class="form-group">
                <label>Manager Password * (minimum 6)</label>
                <input type="password" name="manager_password" minlength="6" required>
            </div>

            <div class="form-group">
                <label>Staff Name *</label>
                <input type="text" name="staff_name" required placeholder="Staff full name">
            </div>

            <div class="form-group">
                <label>Staff Email *</label>
                <input type="email" name="staff_email" required placeholder="staff@hotel.com">
            </div>

            <div class="form-group">
                <label>Staff Password * (minimum 6)</label>
                <input type="password" name="staff_password" minlength="6" required>
            </div>

            <?php endif; ?>

            <div class="form-actions">

                <button type="submit" class="btn-primary">
                    <?= e($formIcon) ?>
                    <?= e($formButton) ?>
                </button>

                <?php if ($isEdit): ?>

                <a href="hotels.php" class="btn-secondary">
                    Cancel
                </a>

                <?php endif; ?>

            </div>

        </form>

    </div>

    <?php if (!$isEdit): ?>
    <script>
    (() => {
        const cards = document.getElementById('roomCards');
        const add = document.getElementById('addRoomCard');
        if (!cards || !add) return;
        let roomIndex = 0;
        const addRoom = () => {
            const i = roomIndex++;
            const card = document.createElement('div');
            card.style.cssText = 'padding:16px;border:1px solid #e3e8f4;border-radius:14px;background:#f8faff;display:grid;grid-template-columns:repeat(5,minmax(120px,1fr)) auto;gap:10px;align-items:end';
            card.innerHTML = `<div><label>Room number *</label><input required name="rooms[${i}][number]" placeholder="101"></div><div><label>Type *</label><input required name="rooms[${i}][type]" value="Standard"></div><div><label>Price *</label><input required type="number" min="0" step="0.01" name="rooms[${i}][price]" placeholder="50.00"></div><div><label>Capacity *</label><input required type="number" min="1" name="rooms[${i}][capacity]" value="1"></div><div><label>Room description</label><textarea name="rooms[${i}][description]" rows="3" maxlength="10000" placeholder="Beds, facilities, bathroom, view and room features"></textarea></div><div><label>Room image *</label><input required type="file" accept="image/jpeg,image/png,image/webp" name="room_images[${i}]"></div><button type="button" class="btn-secondary" title="Remove room">✕</button>`;
            card.querySelector('button').addEventListener('click', () => { if (cards.children.length > 1) card.remove(); });
            cards.appendChild(card);
        };
        add.addEventListener('click', addRoom);
        addRoom();
    })();
    </script>
    <?php endif; ?>


    <!-- =====================================================
         SEARCH / FILTER
    ====================================================== -->

    <div class="hotel-card">

        <div class="hotel-card-header">

            <div>

                <h3>
                    🔎 Search & Filter
                </h3>

                <small>
                    Find hotels quickly.
                </small>

            </div>

        </div>


        <div class="filter-area">

            <form method="GET" class="filter-form">

                <input type="search" name="search" placeholder="Search name, location, phone or email..."
                    value="<?= e($search) ?>">


                <select name="status">

                    <option value="" <?= $statusFilter === ""
                            ? "selected"
                            : ""
                        ?>>
                        All Status
                    </option>

                    <option value="active" <?= $statusFilter === "active"
                            ? "selected"
                            : ""
                        ?>>
                        Active
                    </option>

                    <option value="inactive" <?= $statusFilter === "inactive"
                            ? "selected"
                            : ""
                        ?>>
                        Inactive
                    </option>

                </select>


                <button type="submit">
                    🔎 Search
                </button>


                <a href="hotels.php" class="reset-btn">
                    Reset
                </a>

            </form>

        </div>

    </div>


    <!-- =====================================================
         HOTEL TABLE
    ====================================================== -->

    <div class="hotel-card">

        <div class="hotel-card-header">

            <div>

                <h3>
                    🏨 All Hotels
                </h3>

                <small>
                    Showing
                    <?= number_format(count($hotels)) ?>
                    of
                    <?= number_format($totalHotelsFound) ?>
                    hotels
                </small>

            </div>

            <span class="hotel-stat-label">
                Page <?= $page ?> / <?= $totalPages ?>
            </span>

        </div>


        <div class="table-wrapper">

            <table class="hotel-table">

                <thead>

                    <tr>

                        <th>
                            Hotel
                        </th>

                        <th>
                            Location
                        </th>

                        <th>
                            Contact
                        </th>

                        <th>
                            Rooms
                        </th>

                        <th>
                            Status
                        </th>

                        <th>
                            Actions
                        </th>

                    </tr>

                </thead>


                <tbody>

                    <?php if (!empty($hotels)): ?>

                    <?php foreach ($hotels as $hotel): ?>

                    <?php

                            $hotelName =
                                trim(
                                    (string)(
                                        $hotel["name"]
                                        ?? "Hotel"
                                    )
                                );

                            $initial =
                                strtoupper(
                                    substr(
                                        $hotelName,
                                        0,
                                        1
                                    )
                                );

                            $hotelStatus =
                                strtolower(
                                    trim(
                                        (string)(
                                            $hotel["status"]
                                            ?? "inactive"
                                        )
                                    )
                                );

                            ?>

                    <tr>

                        <!-- HOTEL -->

                        <td>

                            <div class="hotel-name">

                                <div class="hotel-avatar">
                                    🏨
                                </div>

                                <div>

                                    <strong>
                                        <?= e($hotelName) ?>
                                    </strong>

                                    <small>
                                        #<?= (int)$hotel["id"] ?>
                                    </small>

                                </div>

                            </div>

                        </td>


                        <!-- LOCATION -->

                        <td>

                            <?= e(
                                        $hotel["address"]
                                        ?: "—"
                                    ) ?>

                        </td>


                        <!-- CONTACT -->

                        <td>

                            <div>

                                <?= e(
                                            $hotel["phone"]
                                            ?: "—"
                                        ) ?>

                            </div>

                            <div style="
                                            margin-top:4px;
                                            color:var(--muted);
                                            font-size:8px;
                                        ">

                                <?= e(
                                            $hotel["email"]
                                            ?: "—"
                                        ) ?>

                            </div>

                        </td>


                        <!-- ROOMS -->

                        <td>

                            <strong style="
                                            color:var(--text);
                                        ">
                                <?= number_format(
                                            (int)(
                                                $hotel["room_count"]
                                                ?? 0
                                            )
                                        ) ?>
                            </strong>

                        </td>


                        <!-- STATUS -->

                        <td>

                            <span class="hotel-status <?= e(
                                            $hotelStatus
                                        ) ?>">

                                <?= $hotelStatus === "active"
                                            ? "🟢 "
                                            : "🔴 "
                                        ?>

                                <?= e(
                                            ucfirst(
                                                $hotelStatus
                                            )
                                        ) ?>

                            </span>

                        </td>


                        <!-- ACTIONS -->

                        <td>

                            <div class="action-group">

                                <!-- VIEW -->

                                <a href="?view=<?= (int)$hotel["id"] ?>" class="action-btn" title="View">
                                    👁
                                </a>


                                <!-- EDIT -->

                                <a href="?edit=<?= (int)$hotel["id"] ?>#hotel-form" class="action-btn" title="Edit">
                                    ✏️
                                </a>


                                <!-- ADD ROOM -->

                                <a href="room_create.php?hotel_id=<?= (int)$hotel["id"] ?>" class="action-btn" title="Add room">
                                    🛏️
                                </a>


                                <!-- DELETE -->

                                <form method="POST" class="delete-form" onsubmit="
                                                return confirm(
                                                    'Delete <?= e(
                                                        addslashes(
                                                            $hotelName
                                                        )
                                                    ) ?>?'
                                                );
                                            ">

                                    <input type="hidden" name="action" value="delete">

                                    <input type="hidden" name="csrf_token" value="<?= e(
                                                    $csrfToken
                                                ) ?>">

                                    <input type="hidden" name="id" value="<?= (int)$hotel["id"] ?>">

                                    <button type="submit" class="action-btn delete" title="Delete">
                                        🗑️
                                    </button>

                                </form>

                            </div>

                        </td>

                    </tr>

                    <?php endforeach; ?>

                    <?php else: ?>

                    <tr>

                        <td colspan="6" class="empty-state">

                            <div class="empty-icon">
                                🏨
                            </div>

                            <strong>
                                No hotels found
                            </strong>

                            <p>
                                Try another search or create a new hotel.
                            </p>

                        </td>

                    </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>


        <!-- =================================================
             PAGINATION
        ================================================== -->

        <?php if ($totalPages > 1): ?>

        <div class="pagination">

            <div class="pagination-info">

                Showing
                <?= number_format(
                        $offset + 1
                    ) ?>
                -
                <?= number_format(
                        min(
                            $offset + $perPage,
                            $totalHotelsFound
                        )
                    ) ?>
                of
                <?= number_format(
                        $totalHotelsFound
                    ) ?>

            </div>


            <div class="pagination-links">

                <?php if ($page > 1): ?>

                <a href="?<?= http_build_query([
                            "search" => $search,
                            "status" => $statusFilter,
                            "page" => $page - 1
                        ]) ?>">
                    ‹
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

                <?php if ($p === $page): ?>

                <span class="current">
                    <?= $p ?>
                </span>

                <?php else: ?>

                <a href="?<?= http_build_query([
                                "search" => $search,
                                "status" => $statusFilter,
                                "page" => $p
                            ]) ?>">
                    <?= $p ?>
                </a>

                <?php endif; ?>

                <?php endfor; ?>


                <?php if ($page < $totalPages): ?>

                <a href="?<?= http_build_query([
                            "search" => $search,
                            "status" => $statusFilter,
                            "page" => $page + 1
                        ]) ?>">
                    ›
                </a>

                <?php endif; ?>

            </div>

        </div>

        <?php endif; ?>

    </div>

</div>


<!-- =========================================================
     VIEW MODAL
========================================================= -->

<?php if ($viewHotel): ?>

<div class="modal-overlay" onclick="if(event.target===this) window.location='hotels.php'">

    <div class="modal">

        <div class="modal-header">

            <h3>
                🏨 Hotel Details
            </h3>

            <a href="hotels.php" class="modal-close" style="text-decoration:none;">
                ×
            </a>

        </div>


        <div class="modal-body">

            <div class="detail-row">

                <span>
                    Hotel ID
                </span>

                <strong>
                    #<?= (int)$viewHotel["id"] ?>
                </strong>

            </div>


            <div class="detail-row">

                <span>
                    Hotel Name
                </span>

                <strong>
                    <?= e(
                        $viewHotel["name"]
                    ) ?>
                </strong>

            </div>


            <div class="detail-row">

                <span>
                    Location
                </span>

                <strong>
                    <?= e(
                        $viewHotel["address"]
                        ?: "—"
                    ) ?>
                </strong>

            </div>


            <div class="detail-row">

                <span>
                    Phone
                </span>

                <strong>
                    <?= e(
                        $viewHotel["phone"]
                        ?: "—"
                    ) ?>
                </strong>

            </div>


            <div class="detail-row">

                <span>
                    Email
                </span>

                <strong>
                    <?= e(
                        $viewHotel["email"]
                        ?: "—"
                    ) ?>
                </strong>

            </div>


            <div class="detail-row">

                <span>
                    Rooms
                </span>

                <strong>
                    <?= number_format(
                        (int)(
                            $viewHotel["room_count"]
                            ?? 0
                        )
                    ) ?>
                </strong>

            </div>


            <div class="detail-row">

                <span>
                    Status
                </span>

                <strong>

                    <?= strtolower(
                        (string)$viewHotel["status"]
                    ) === "active"
                        ? "🟢 Active"
                        : "🔴 Inactive"
                    ?>

                </strong>

            </div>

            <div class="modal-room-section">

                <div class="modal-room-heading">
                    <h4>🛏️ Room Details</h4>
                    <a href="room_create.php?hotel_id=<?= (int)$viewHotel['id'] ?>">＋ Add Room</a>
                </div>

                <div class="modal-rooms">
                    <?php foreach ($viewRooms as $room): ?>
                        <?php $roomStatus = strtolower((string)($room['status'] ?? 'available')); ?>
                        <div class="modal-room">
                            <span class="modal-room-number">
                                <?= e($room['room_number']) ?>
                            </span>
                            <div>
                                <b><?= e($room['room_type'] ?: 'Standard Room') ?></b>
                                <small>
                                    ♙ <?= max(1, (int)($room['capacity'] ?? 1)) ?> guests
                                    · <?= e(ucfirst($roomStatus)) ?>
                                </small>
                            </div>
                            <div class="modal-room-price">
                                $<?= number_format((float)($room['price'] ?? 0), 2) ?>
                                <span class="<?= e($roomStatus) ?>">per night</span>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <?php if (!$viewRooms): ?>
                        <p class="modal-room-empty">
                            No rooms have been added to this hotel yet.
                        </p>
                    <?php endif; ?>
                </div>

            </div>

        </div>

    </div>

</div>

<?php endif; ?>


<script>
/*
|--------------------------------------------------------------------------
| AUTO HIDE ALERT
|--------------------------------------------------------------------------
*/

setTimeout(function() {

    document
        .querySelectorAll(".alert")
        .forEach(function(alert) {

            alert.style.transition =
                "opacity .4s";

            alert.style.opacity = "0";

            setTimeout(function() {
                alert.remove();
            }, 400);

        });

}, 5000);


/*
|--------------------------------------------------------------------------
| SCROLL TO FORM WHEN EDITING
|--------------------------------------------------------------------------
*/

<?php if ($isEdit): ?>

window.addEventListener(
    "load",
    function() {

        const form =
            document.getElementById(
                "hotel-form"
            );

        if (form) {

            form.scrollIntoView({
                behavior: "smooth",
                block: "start"
            });

        }

    }
);

<?php endif; ?>
</script>

<?php

$pageContent =
    ob_get_clean();

/*
|--------------------------------------------------------------------------
| HEADER + SIDEBAR
|--------------------------------------------------------------------------
*/

require_once dirname(__DIR__)
    . "/includes/header-sidebar.php";
?>
