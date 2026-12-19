<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTELPRO - CREATE HOTEL PROCESS
|--------------------------------------------------------------------------
| File: admin/hotel_store.php
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . "/config/database.php";

/*
|--------------------------------------------------------------------------
| HELPER
|--------------------------------------------------------------------------
*/

function redirectWithMessage(
    string $url,
    string $type,
    string $message
): never {

    $_SESSION[$type] = $message;

    header("Location: " . $url);
    exit;
}

/*
|--------------------------------------------------------------------------
| AUTHENTICATION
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
| ONLY POST
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: hotel_create.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| CSRF
|--------------------------------------------------------------------------
*/

$sessionToken = (string)(
    $_SESSION["csrf_token"] ?? ""
);

$formToken = (string)(
    $_POST["csrf_token"] ?? ""
);

if (
    $sessionToken === "" ||
    $formToken === "" ||
    !hash_equals(
        $sessionToken,
        $formToken
    )
) {
    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Invalid security token. Please try again."
    );
}

/*
|--------------------------------------------------------------------------
| GET DATA
|--------------------------------------------------------------------------
*/

$name = trim(
    (string)($_POST["name"] ?? "")
);

$location = trim(
    (string)($_POST["location"] ?? "")
);

$status = strtolower(
    trim(
        (string)($_POST["status"] ?? "active")
    )
);

/*
|--------------------------------------------------------------------------
| VALIDATION
|--------------------------------------------------------------------------
*/

if ($name === "") {
    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Hotel name is required."
    );
}

if (mb_strlen($name) < 2) {
    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Hotel name must contain at least 2 characters."
    );
}

if (mb_strlen($name) > 150) {
    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Hotel name must not exceed 150 characters."
    );
}

if ($location === "") {
    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Hotel location is required."
    );
}

if (mb_strlen($location) > 255) {
    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Location must not exceed 255 characters."
    );
}

$allowedStatus = [
    "active",
    "inactive"
];

if (!in_array($status, $allowedStatus, true)) {
    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Invalid hotel status."
    );
}

/*
|--------------------------------------------------------------------------
| DUPLICATE HOTEL
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->prepare("
        SELECT id
        FROM hotels
        WHERE LOWER(TRIM(name)) = LOWER(TRIM(:name))
        LIMIT 1
    ");

    $stmt->execute([
        ":name" => $name
    ]);

    if ($stmt->fetch(PDO::FETCH_ASSOC)) {

        redirectWithMessage(
            "hotel_create.php",
            "error",
            "A hotel with this name already exists."
        );
    }

} catch (PDOException $e) {

    error_log(
        "Hotel duplicate check: " .
        $e->getMessage()
    );

    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Unable to validate hotel information."
    );
}

/*
|--------------------------------------------------------------------------
| IMAGE VALIDATION
|--------------------------------------------------------------------------
*/

if (
    !isset($_FILES["image"]) ||
    !is_array($_FILES["image"])
) {
    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Please upload a hotel image."
    );
}

$image = $_FILES["image"];

$uploadError = (int)(
    $image["error"] ?? UPLOAD_ERR_NO_FILE
);

if ($uploadError !== UPLOAD_ERR_OK) {

    $message = match ($uploadError) {

        UPLOAD_ERR_INI_SIZE,
        UPLOAD_ERR_FORM_SIZE =>
            "Image is too large.",

        UPLOAD_ERR_PARTIAL =>
            "Image upload was incomplete.",

        UPLOAD_ERR_NO_FILE =>
            "Please upload a hotel image.",

        UPLOAD_ERR_NO_TMP_DIR =>
            "Temporary upload directory is missing.",

        UPLOAD_ERR_CANT_WRITE =>
            "Unable to save uploaded image.",

        UPLOAD_ERR_EXTENSION =>
            "Image upload was blocked by the server.",

        default =>
            "Image upload failed."
    };

    redirectWithMessage(
        "hotel_create.php",
        "error",
        $message
    );
}

/*
|--------------------------------------------------------------------------
| FILE SIZE
|--------------------------------------------------------------------------
*/

$maxSize = 5 * 1024 * 1024;

$fileSize = (int)(
    $image["size"] ?? 0
);

if ($fileSize <= 0) {
    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Invalid image file."
    );
}

if ($fileSize > $maxSize) {
    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Image must be less than 5MB."
    );
}

/*
|--------------------------------------------------------------------------
| TEMP FILE
|--------------------------------------------------------------------------
*/

$tmpFile = (string)(
    $image["tmp_name"] ?? ""
);

if (
    $tmpFile === "" ||
    !is_uploaded_file($tmpFile)
) {
    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Invalid uploaded file."
    );
}

/*
|--------------------------------------------------------------------------
| MIME TYPE
|--------------------------------------------------------------------------
*/

$finfo = new finfo(FILEINFO_MIME_TYPE);

$mimeType = $finfo->file($tmpFile);

$allowedTypes = [

    "image/jpeg" => "jpg",
    "image/png"  => "png",
    "image/webp" => "webp"

];

if (!isset($allowedTypes[$mimeType])) {

    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Only JPG, PNG and WEBP images are allowed."
    );
}

/*
|--------------------------------------------------------------------------
| IMAGE DIMENSIONS
|--------------------------------------------------------------------------
*/

$imageInfo = @getimagesize($tmpFile);

if ($imageInfo === false) {

    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Invalid image file."
    );
}

$imageWidth = (int)(
    $imageInfo[0] ?? 0
);

$imageHeight = (int)(
    $imageInfo[1] ?? 0
);

if (
    $imageWidth < 200 ||
    $imageHeight < 200
) {

    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Image must be at least 200 × 200 pixels."
    );
}

if (
    $imageWidth > 6000 ||
    $imageHeight > 6000
) {

    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Image dimensions are too large."
    );
}

/*
|--------------------------------------------------------------------------
| UPLOAD DIRECTORY
|--------------------------------------------------------------------------
*/

$uploadDirectory =
    dirname(__DIR__) .
    "/uploads/hotels/";

/*
|--------------------------------------------------------------------------
| CREATE DIRECTORY
|--------------------------------------------------------------------------
*/

if (!is_dir($uploadDirectory)) {

    if (
        !mkdir(
            $uploadDirectory,
            0755,
            true
        )
    ) {

        redirectWithMessage(
            "hotel_create.php",
            "error",
            "Unable to create upload directory."
        );
    }
}

if (!is_writable($uploadDirectory)) {

    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Upload directory is not writable."
    );
}

/*
|--------------------------------------------------------------------------
| GENERATE UNIQUE NAME
|--------------------------------------------------------------------------
*/

$extension =
    $allowedTypes[$mimeType];

try {

    $randomName =
        bin2hex(
            random_bytes(16)
        );

} catch (Throwable $e) {

    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Unable to generate secure image name."
    );
}

$imageName =
    "hotel_" .
    date("Ymd_His") .
    "_" .
    $randomName .
    "." .
    $extension;

$filePath =
    $uploadDirectory .
    $imageName;

/*
|--------------------------------------------------------------------------
| MOVE FILE
|--------------------------------------------------------------------------
*/

if (
    !move_uploaded_file(
        $tmpFile,
        $filePath
    )
) {

    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Failed to save hotel image."
    );
}

/*
|--------------------------------------------------------------------------
| DATABASE INSERT
|--------------------------------------------------------------------------
*/

try {

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO hotels
        (
            name,
            location,
            image,
            status,
            created_at
        )
        VALUES
        (
            :name,
            :location,
            :image,
            :status,
            NOW()
        )
    ");

    $stmt->execute([

        ":name" =>
            $name,

        ":location" =>
            $location,

        ":image" =>
            $imageName,

        ":status" =>
            $status

    ]);

    $hotelId =
        (int)$pdo->lastInsertId();

    $pdo->commit();

    $_SESSION["success"] =
        "Hotel #{$hotelId} created successfully.";

    header(
        "Location: hotels.php"
    );

    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    /*
    | Delete uploaded image
    */

    if (
        $filePath !== null &&
        is_file($filePath)
    ) {
        @unlink($filePath);
    }

    error_log(
        "Hotel creation error: " .
        $e->getMessage()
    );

    redirectWithMessage(
        "hotel_create.php",
        "error",
        "Unable to create hotel. Please try again."
    );
}