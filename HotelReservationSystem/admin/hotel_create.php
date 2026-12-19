<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTELPRO - CREATE HOTEL
|--------------------------------------------------------------------------
| File: admin/hotel_store.php
|
| Function:
| - Admin authentication
| - CSRF protection
| - Form validation
| - Duplicate hotel checking
| - Image upload
| - Database insert
| - Transaction
| - Error handling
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

function redirectMessage(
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
| ONLY POST
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] !== "POST") {

    header("Location: hotels.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| CSRF TOKEN
|--------------------------------------------------------------------------
*/

$sessionCsrf = (string)(
    $_SESSION["csrf_token"] ?? ""
);

$formCsrf = (string)(
    $_POST["csrf_token"] ?? ""
);

if (
    $sessionCsrf === "" ||
    $formCsrf === "" ||
    !hash_equals(
        $sessionCsrf,
        $formCsrf
    )
) {

    redirectMessage(
        "hotel_create.php",
        "error",
        "Invalid security token. Please try again."
    );
}

/*
|--------------------------------------------------------------------------
| GET FORM DATA
|--------------------------------------------------------------------------
*/

$name = trim(
    (string)($_POST["name"] ?? "")
);

$location = trim(
    (string)($_POST["location"] ?? "")
);

$description = trim(
    (string)($_POST["description"] ?? "")
);

$phone = trim(
    (string)($_POST["phone"] ?? "")
);

$email = trim(
    (string)($_POST["email"] ?? "")
);

$website = trim(
    (string)($_POST["website"] ?? "")
);

$rating = (float)(
    $_POST["rating"] ?? 5
);

$status = strtolower(
    trim(
        (string)($_POST["status"] ?? "active")
    )
);

/*
|--------------------------------------------------------------------------
| SAVE OLD FORM DATA
|--------------------------------------------------------------------------
*/

$_SESSION["old_hotel"] = [

    "name" =>
        $name,

    "location" =>
        $location,

    "description" =>
        $description,

    "phone" =>
        $phone,

    "email" =>
        $email,

    "website" =>
        $website,

    "rating" =>
        $rating,

    "status" =>
        $status

];

/*
|--------------------------------------------------------------------------
| VALIDATE NAME
|--------------------------------------------------------------------------
*/

if ($name === "") {

    redirectMessage(
        "hotel_create.php",
        "error",
        "Hotel name is required."
    );
}

if (mb_strlen($name) < 2) {

    redirectMessage(
        "hotel_create.php",
        "error",
        "Hotel name must contain at least 2 characters."
    );
}

if (mb_strlen($name) > 150) {

    redirectMessage(
        "hotel_create.php",
        "error",
        "Hotel name must not exceed 150 characters."
    );
}

/*
|--------------------------------------------------------------------------
| VALIDATE LOCATION
|--------------------------------------------------------------------------
*/

if ($location === "") {

    redirectMessage(
        "hotel_create.php",
        "error",
        "Hotel location is required."
    );
}

if (mb_strlen($location) > 255) {

    redirectMessage(
        "hotel_create.php",
        "error",
        "Location must not exceed 255 characters."
    );
}

/*
|--------------------------------------------------------------------------
| VALIDATE DESCRIPTION
|--------------------------------------------------------------------------
*/

if (mb_strlen($description) > 5000) {

    redirectMessage(
        "hotel_create.php",
        "error",
        "Description must not exceed 5000 characters."
    );
}

/*
|--------------------------------------------------------------------------
| VALIDATE PHONE
|--------------------------------------------------------------------------
*/

if (mb_strlen($phone) > 30) {

    redirectMessage(
        "hotel_create.php",
        "error",
        "Phone number is too long."
    );
}

/*
|--------------------------------------------------------------------------
| VALIDATE EMAIL
|--------------------------------------------------------------------------
*/

if (
    $email !== "" &&
    !filter_var(
        $email,
        FILTER_VALIDATE_EMAIL
    )
) {

    redirectMessage(
        "hotel_create.php",
        "error",
        "Please enter a valid email address."
    );
}

if (mb_strlen($email) > 150) {

    redirectMessage(
        "hotel_create.php",
        "error",
        "Email address is too long."
    );
}

/*
|--------------------------------------------------------------------------
| VALIDATE WEBSITE
|--------------------------------------------------------------------------
*/

if ($website !== "") {

    if (
        !filter_var(
            $website,
            FILTER_VALIDATE_URL
        )
    ) {

        redirectMessage(
            "hotel_create.php",
            "error",
            "Please enter a valid website URL."
        );
    }

    if (mb_strlen($website) > 255) {

        redirectMessage(
            "hotel_create.php",
            "error",
            "Website URL is too long."
        );
    }
}

/*
|--------------------------------------------------------------------------
| VALIDATE RATING
|--------------------------------------------------------------------------
*/

if (
    $rating < 1 ||
    $rating > 5
) {

    redirectMessage(
        "hotel_create.php",
        "error",
        "Rating must be between 1 and 5."
    );
}

/*
|--------------------------------------------------------------------------
| NORMALIZE RATING
|--------------------------------------------------------------------------
*/

$rating = round(
    $rating,
    1
);

/*
|--------------------------------------------------------------------------
| VALIDATE STATUS
|--------------------------------------------------------------------------
*/

$allowedStatus = [
    "active",
    "inactive"
];

if (
    !in_array(
        $status,
        $allowedStatus,
        true
    )
) {

    redirectMessage(
        "hotel_create.php",
        "error",
        "Invalid hotel status."
    );
}

/*
|--------------------------------------------------------------------------
| CHECK DUPLICATE HOTEL
|--------------------------------------------------------------------------
*/

try {

    $duplicateStmt = $pdo->prepare("
        SELECT id
        FROM hotels
        WHERE LOWER(TRIM(name))
            = LOWER(TRIM(:name))
        LIMIT 1
    ");

    $duplicateStmt->execute([
        ":name" => $name
    ]);

    $duplicateHotel =
        $duplicateStmt->fetch(
            PDO::FETCH_ASSOC
        );

    if ($duplicateHotel) {

        redirectMessage(
            "hotel_create.php",
            "error",
            "A hotel with this name already exists."
        );
    }

} catch (PDOException $e) {

    error_log(
        "Hotel duplicate check error: " .
        $e->getMessage()
    );

    redirectMessage(
        "hotel_create.php",
        "error",
        "Unable to validate hotel information."
    );
}

/*
|--------------------------------------------------------------------------
| IMAGE
|--------------------------------------------------------------------------
*/

$imageName = null;
$imagePath = null;

/*
|--------------------------------------------------------------------------
| IMAGE UPLOAD
|--------------------------------------------------------------------------
*/

if (
    isset($_FILES["image"]) &&
    is_array($_FILES["image"]) &&
    (int)($_FILES["image"]["error"] ?? UPLOAD_ERR_NO_FILE)
        !== UPLOAD_ERR_NO_FILE
) {

    $file = $_FILES["image"];

    /*
    |--------------------------------------------------------------
    | Upload error
    |--------------------------------------------------------------
    */

    $uploadError =
        (int)($file["error"] ?? UPLOAD_ERR_NO_FILE);

    if ($uploadError !== UPLOAD_ERR_OK) {

        $errorMessage = match ($uploadError) {

            UPLOAD_ERR_INI_SIZE,
            UPLOAD_ERR_FORM_SIZE =>
                "Image is too large.",

            UPLOAD_ERR_PARTIAL =>
                "Image upload was incomplete.",

            UPLOAD_ERR_NO_TMP_DIR =>
                "Temporary upload directory is missing.",

            UPLOAD_ERR_CANT_WRITE =>
                "Unable to save uploaded image.",

            UPLOAD_ERR_EXTENSION =>
                "Image upload was blocked by server.",

            default =>
                "Image upload failed."
        };

        redirectMessage(
            "hotel_create.php",
            "error",
            $errorMessage
        );
    }

    /*
    |--------------------------------------------------------------
    | File size
    |--------------------------------------------------------------
    */

    $maxFileSize =
        5 * 1024 * 1024;

    $fileSize =
        (int)($file["size"] ?? 0);

    if ($fileSize <= 0) {

        redirectMessage(
            "hotel_create.php",
            "error",
            "Invalid image file."
        );
    }

    if ($fileSize > $maxFileSize) {

        redirectMessage(
            "hotel_create.php",
            "error",
            "Image must be less than 5MB."
        );
    }

    /*
    |--------------------------------------------------------------
    | Temporary file
    |--------------------------------------------------------------
    */

    $tmpFile =
        (string)($file["tmp_name"] ?? "");

    if (
        $tmpFile === "" ||
        !is_uploaded_file($tmpFile)
    ) {

        redirectMessage(
            "hotel_create.php",
            "error",
            "Invalid uploaded file."
        );
    }

    /*
    |--------------------------------------------------------------
    | MIME type
    |--------------------------------------------------------------
    */

    $finfo =
        new finfo(FILEINFO_MIME_TYPE);

    $mimeType =
        $finfo->file($tmpFile);

    $allowedTypes = [

        "image/jpeg" =>
            "jpg",

        "image/png" =>
            "png",

        "image/webp" =>
            "webp"

    ];

    if (
        !isset(
            $allowedTypes[$mimeType]
        )
    ) {

        redirectMessage(
            "hotel_create.php",
            "error",
            "Only JPG, PNG and WEBP images are allowed."
        );
    }

    /*
    |--------------------------------------------------------------
    | Image dimensions
    |--------------------------------------------------------------
    */

    $imageInfo =
        @getimagesize($tmpFile);

    if ($imageInfo === false) {

        redirectMessage(
            "hotel_create.php",
            "error",
            "Invalid image file."
        );
    }

    $width =
        (int)($imageInfo[0] ?? 0);

    $height =
        (int)($imageInfo[1] ?? 0);

    if (
        $width < 200 ||
        $height < 200
    ) {

        redirectMessage(
            "hotel_create.php",
            "error",
            "Image must be at least 200 × 200 pixels."
        );
    }

    if (
        $width > 6000 ||
        $height > 6000
    ) {

        redirectMessage(
            "hotel_create.php",
            "error",
            "Image dimensions are too large."
        );
    }

    /*
    |--------------------------------------------------------------
    | Upload directory
    |--------------------------------------------------------------
    */

    $uploadDir =
        dirname(__DIR__) .
        "/uploads/hotels/";

    if (!is_dir($uploadDir)) {

        if (
            !mkdir(
                $uploadDir,
                0755,
                true
            )
        ) {

            redirectMessage(
                "hotel_create.php",
                "error",
                "Unable to create upload directory."
            );
        }
    }

    if (!is_writable($uploadDir)) {

        redirectMessage(
            "hotel_create.php",
            "error",
            "Upload directory is not writable."
        );
    }

    /*
    |--------------------------------------------------------------
    | Generate secure filename
    |--------------------------------------------------------------
    */

    try {

        $randomName =
            bin2hex(
                random_bytes(16)
            );

    } catch (Throwable $e) {

        redirectMessage(
            "hotel_create.php",
            "error",
            "Unable to generate secure filename."
        );
    }

    $extension =
        $allowedTypes[$mimeType];

    $imageName =
        "hotel_" .
        date("Ymd_His") .
        "_" .
        $randomName .
        "." .
        $extension;

    $imagePath =
        $uploadDir .
        $imageName;

    /*
    |--------------------------------------------------------------
    | Move uploaded image
    |--------------------------------------------------------------
    */

    if (
        !move_uploaded_file(
            $tmpFile,
            $imagePath
        )
    ) {

        redirectMessage(
            "hotel_create.php",
            "error",
            "Unable to save hotel image."
        );
    }
}

/*
|--------------------------------------------------------------------------
| DATABASE INSERT
|--------------------------------------------------------------------------
*/

try {

    /*
    |--------------------------------------------------------------
    | TRANSACTION
    |--------------------------------------------------------------
    */

    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------
    | INSERT
    |--------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        INSERT INTO hotels
        (
            name,
            location,
            description,
            phone,
            email,
            website,
            rating,
            status,
            image,
            created_at
        )
        VALUES
        (
            :name,
            :location,
            :description,
            :phone,
            :email,
            :website,
            :rating,
            :status,
            :image,
            NOW()
        )
    ");

    $stmt->execute([

        ":name" =>
            $name,

        ":location" =>
            $location,

        ":description" =>
            $description !== ""
                ? $description
                : null,

        ":phone" =>
            $phone !== ""
                ? $phone
                : null,

        ":email" =>
            $email !== ""
                ? $email
                : null,

        ":website" =>
            $website !== ""
                ? $website
                : null,

        ":rating" =>
            $rating,

        ":status" =>
            $status,

        ":image" =>
            $imageName

    ]);

    /*
    |--------------------------------------------------------------
    | HOTEL ID
    |--------------------------------------------------------------
    */

    $hotelId =
        (int)$pdo->lastInsertId();

    /*
    |--------------------------------------------------------------
    | COMMIT
    |--------------------------------------------------------------
    */

    $pdo->commit();

    /*
    |--------------------------------------------------------------
    | CLEAR OLD FORM
    |--------------------------------------------------------------
    */

    unset(
        $_SESSION["old_hotel"]
    );

    /*
    |--------------------------------------------------------------
    | SUCCESS
    |--------------------------------------------------------------
    */

    $_SESSION["success"] =
        "Hotel #{$hotelId} created successfully.";

    header(
        "Location: hotels.php"
    );

    exit;

} catch (Throwable $e) {

    /*
    |--------------------------------------------------------------
    | ROLLBACK
    |--------------------------------------------------------------
    */

    if (
        $pdo->inTransaction()
    ) {
        $pdo->rollBack();
    }

    /*
    |--------------------------------------------------------------
    | DELETE IMAGE
    |--------------------------------------------------------------
    */

    if (
        $imagePath !== null &&
        is_file($imagePath)
    ) {

        @unlink($imagePath);
    }

    /*
    |--------------------------------------------------------------
    | LOG ERROR
    |--------------------------------------------------------------
    */

    error_log(
        "Hotel creation error: " .
        $e->getMessage()
    );

    /*
    |--------------------------------------------------------------
    | USER MESSAGE
    |--------------------------------------------------------------
    */

    redirectMessage(
        "hotel_create.php",
        "error",
        "Unable to create hotel. Please try again."
    );
}