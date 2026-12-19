<?php
declare(strict_types=1);

// Former QR page. Redirect old payment_id links to the current verified KHQR
// payment page so all providers use one safe status-checking flow.
if (session_status() === PHP_SESSION_NONE) session_start();
require_once dirname(__DIR__) . '/config/database.php';
if (!isset($_SESSION['user'])) { header('Location: ../auth/login.php'); exit; }
$paymentId = (int)($_GET['payment_id'] ?? 0);
$stmt = $pdo->prepare('SELECT p.transaction_id FROM payments p JOIN reservations r ON r.id=p.reservation_id WHERE p.id=? AND r.user_id=? LIMIT 1');
$stmt->execute([$paymentId, (int)$_SESSION['user']['id']]);
$transactionId = (string)$stmt->fetchColumn();
header('Location: ' . ($transactionId === '' ? 'reservations.php' : 'payment.php?transaction_id=' . rawurlencode($transactionId)));
exit;
