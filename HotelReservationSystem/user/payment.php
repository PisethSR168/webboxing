<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require dirname(__DIR__) . '/config/database.php';
require dirname(__DIR__) . '/includes/auth.php';
requireLogin();
$q = $pdo->prepare('SELECT p.reservation_id FROM payments p JOIN reservations r ON r.id=p.reservation_id WHERE p.transaction_id=? AND r.user_id=?');
$q->execute([(string)($_GET['transaction_id'] ?? ''), (int)$_SESSION['user']['id']]);
$id = (int)$q->fetchColumn();
if (!$id) {
    http_response_code(404);
    exit('Payment not found.');
}
header('Location: bank_payment.php?reservation_id=' . $id);
exit;