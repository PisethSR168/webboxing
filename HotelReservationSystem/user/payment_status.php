<?php
declare(strict_types=1);

// Compatibility page for old links. The active Bakong payment screen uses a
// transaction ID, because it is unique and checked for ownership.
if (session_status() === PHP_SESSION_NONE) session_start();
require_once dirname(__DIR__) . '/config/database.php';
if (!isset($_SESSION['user'])) { header('Location: ../auth/login.php'); exit; }

$paymentId = (int)($_GET['payment_id'] ?? 0);
if ($paymentId < 1) { header('Location: reservations.php'); exit; }
$stmt = $pdo->prepare('SELECT p.transaction_id FROM payments p INNER JOIN reservations r ON r.id=p.reservation_id WHERE p.id=? AND r.user_id=? LIMIT 1');
$stmt->execute([$paymentId, (int)$_SESSION['user']['id']]);
$transactionId = (string)$stmt->fetchColumn();
if ($transactionId === '') { http_response_code(404); exit('Payment not found.'); }
header('Location: payment.php?transaction_id=' . rawurlencode($transactionId));
exit;
