<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . '/config/database.php';

if (!isset($_SESSION['user'])) {
    header('Location: ../auth/login.php');
    exit;
}

$userId = (int)($_SESSION['user']['id'] ?? 0);
$transactionId = trim((string)($_GET['transaction_id'] ?? ''));

$stmt = $pdo->prepare("
    SELECT
        p.*,
        h.name AS hotel_name,
        rm.room_number
    FROM payments p
    INNER JOIN reservations r ON r.id = p.reservation_id
    INNER JOIN rooms rm ON rm.id = r.room_id
    INNER JOIN hotels h ON h.id = rm.hotel_id
    WHERE p.transaction_id = ?
      AND r.user_id = ?
      AND p.status = 'paid'
    LIMIT 1
");

$stmt->execute([$transactionId, $userId]);
$payment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$payment) {
    exit('Paid transaction not found.');
}

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Payment Successful</title>
<style>
body{font-family:Arial;background:#f8fafc;min-height:100vh;display:grid;place-items:center;margin:0}.card{background:#fff;padding:36px;border-radius:24px;max-width:480px;width:90%;text-align:center;box-shadow:0 20px 60px rgba(0,0,0,.1)}.ok{font-size:54px}a{display:inline-block;margin-top:20px;background:#2563eb;color:white;padding:12px 18px;border-radius:12px;text-decoration:none}
</style>
<link rel="stylesheet" href="../assets/css/user-modern.css">
<script src="../assets/js/user-modern.js" defer></script>
</head>
<body>
<div class="card">
<div class="ok">✅</div>
<h1>Payment Successful</h1>
<p><?= e($payment['hotel_name']) ?> · Room <?= e($payment['room_number']) ?></p>
<p><?= number_format((float)$payment['amount'],2) ?> <?= e($payment['currency']) ?></p>
<p>Transaction: <?= e($payment['transaction_id']) ?></p>
<a href="reservations.php">My Reservations</a>
</div>
</body>
</html>
