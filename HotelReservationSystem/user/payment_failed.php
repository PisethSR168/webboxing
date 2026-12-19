<?php

declare(strict_types=1);

session_start();

if (!isset($_SESSION['user'])) {
    header('Location: ../auth/login.php');
    exit;
}

$transactionId =
    trim(
        (string)(
            $_GET['transaction_id'] ?? ''
        )
    );
?>

<!DOCTYPE html>
<html>

<head>

    <meta charset="UTF-8">

    <title>Payment Failed</title>

    <style>
    body {
        font-family: Arial;

        background: #fef2f2;

        display: flex;

        justify-content: center;

        align-items: center;

        min-height: 100vh;
    }

    .card {

        width: 420px;

        padding: 40px;

        text-align: center;

        background: white;

        border-radius: 24px;

        box-shadow:
            0 20px 50px rgba(0, 0, 0, .1);
    }

    .icon {
        font-size: 70px;
    }

    .failed {
        color: #b91c1c;
    }

    a {

        display: inline-block;

        margin-top: 20px;

        padding: 12px 20px;

        border-radius: 12px;

        background: #b91c1c;

        color: white;

        text-decoration: none;
    }
    </style>

<link rel="stylesheet" href="../assets/css/user-modern.css">
<script src="../assets/js/user-modern.js" defer></script>
</head>

<body>

    <div class="card">

        <div class="icon">
            ❌
        </div>

        <h1 class="failed">
            Payment Failed
        </h1>

        <p>
            Your payment could not be completed.
        </p>

        <a href="booking.php">
            Try Again
        </a>

    </div>

</body>

</html>