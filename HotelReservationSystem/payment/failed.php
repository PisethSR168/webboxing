<?php

declare(strict_types=1);

session_start();

require_once dirname(__DIR__) .
    "/config/database.php";

if (!isset($_SESSION["user"])) {
    exit("Unauthorized");
}

$paymentId =
    (int)(
        $_GET["payment_id"] ?? 0
    );

header(
    "Location: ../user/payment_failed.php?payment_id="
    . $paymentId
);

exit;