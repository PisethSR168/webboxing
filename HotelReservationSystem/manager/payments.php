<?php
require __DIR__ . '/_manager.php';
$flash = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    managerVerifyCsrf();
    $paymentId = (int)($_POST['payment_id'] ?? 0);
    try {
        wbConfirmPayment($pdo, $paymentId, wbActor($pdo, $managerId));
        $flash = 'Payment confirmed. The reservation is now confirmed.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $e->getMessage();
    }
}
$payments = $pdo->prepare("SELECT p.*,r.id reservation_id,r.status reservation_status,rm.room_number,u.name guest_name FROM payments p JOIN reservations r ON r.id=p.reservation_id JOIN rooms rm ON rm.id=r.room_id LEFT JOIN users u ON u.id=r.user_id WHERE rm.hotel_id=? ORDER BY p.created_at DESC");
$payments->execute([$managerHotelId]);
$payments = $payments->fetchAll(PDO::FETCH_ASSOC);
managerLayoutStart('Payment Confirmation');
?>
<?php if ($flash): ?><div class="flash"><?= me($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="flash error"><?= me($error) ?></div><?php endif; ?>
<section class="panel"><div class="head"><div><h2>Confirm guest payments</h2><small>Only confirm after checking the bank, Bakong, or cash payment. This action confirms the reservation.</small></div></div>
<table><tr><th>Transaction</th><th>Guest / Room</th><th>Amount</th><th>Method</th><th>Payment</th><th>Action</th></tr>
<?php foreach ($payments as $payment): ?><tr><td><?= me($payment['transaction_id']) ?></td><td><strong><?= me($payment['guest_name'] ?? 'Guest') ?></strong><br><small>Room <?= me($payment['room_number']) ?> · Booking #<?= (int)$payment['reservation_id'] ?></small></td><td><?= me($payment['currency'] ?? 'USD') ?> <?= number_format((float)$payment['amount'],2) ?></td><td><?= me($payment['provider']) ?><?php if (!empty($payment['account_number'])): ?><br><small>Account <?= me($payment['account_number']) ?></small><?php endif; ?></td><td><span class="badge <?= me(strtolower($payment['status'])) ?>"><?= me(ucfirst($payment['status'])) ?></span></td><td><?php if ($payment['status'] === 'pending'): ?><form method="post" onsubmit="return confirm('Confirm this payment and reservation?')"><input type="hidden" name="csrf" value="<?= me(managerCsrf()) ?>"><input type="hidden" name="payment_id" value="<?= (int)$payment['id'] ?>"><button class="btn" type="submit">Confirm payment</button></form><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$payments): ?><tr><td colspan="6">No payments for this hotel.</td></tr><?php endif; ?></table></section>
<?php managerLayoutEnd(); ?>
