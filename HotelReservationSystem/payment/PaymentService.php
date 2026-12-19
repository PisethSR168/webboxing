<?php
declare(strict_types=1);

require_once __DIR__ . '/PaymentProvider.php';
require_once __DIR__ . '/providers/ABAProvider.php';
require_once __DIR__ . '/providers/BakongProvider.php';

final class PaymentService
{
    public function __construct(private PDO $pdo) {}

    private function provider(string $name): PaymentProvider
    {
        return match (strtolower(trim($name))) {
            'aba' => new ABAProvider(),
            'bakong', 'khqr' => new BakongProvider(),
            default => throw new RuntimeException('Unsupported payment provider: ' . $name),
        };
    }

    public function create(int $reservationId, float $amount, string $currency = 'USD', string $providerName = 'bakong', array $metadata = []): array
    {
        if ($reservationId <= 0 || $amount <= 0) throw new RuntimeException('Invalid reservation or payment amount.');
        $providerName = strtolower(trim($providerName));

        $stmt = $this->pdo->prepare("SELECT * FROM payments WHERE reservation_id=? AND status IN ('pending','paid') ORDER BY id DESC LIMIT 1");
        $stmt->execute([$reservationId]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($existing && (strtolower((string)$existing['status']) === 'paid' || !empty($existing['qr_code']))) return $existing;
        if ($existing) $this->pdo->prepare("DELETE FROM payments WHERE id=? AND status='pending'")->execute([(int)$existing['id']]);

        $transactionId = 'HOTEL-' . $reservationId . '-' . strtoupper(bin2hex(random_bytes(4)));
        $result = $this->provider($providerName)->createPayment($transactionId, $amount, strtoupper($currency), $metadata);
        if (!($result['success'] ?? false)) throw new RuntimeException((string)($result['message'] ?? 'Payment provider failed.'));

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("INSERT INTO payments
                (reservation_id,transaction_id,amount,currency,provider,qr_code,qr_md5,deeplink,provider_transaction_id,status,created_at)
                VALUES (?,?,?,?,?,?,?,?,?,'pending',CURRENT_TIMESTAMP)");
            $stmt->execute([
                $reservationId, $transactionId, $amount, strtoupper($currency), $providerName,
                $result['qr_payload'] ?? $result['qr_code'] ?? null, $result['qr_md5'] ?? null,
                $result['deeplink'] ?? null, $result['provider_transaction_id'] ?? null,
            ]);
            $paymentId = (int)$this->pdo->lastInsertId();
            $this->pdo->prepare("UPDATE reservations SET payment_status='pending' WHERE id=?")->execute([$reservationId]);
            $this->pdo->commit();
            return [
                'id' => $paymentId, 'reservation_id' => $reservationId, 'transaction_id' => $transactionId,
                'amount' => $amount, 'currency' => strtoupper($currency), 'provider' => $providerName,
                'status' => 'pending', 'qr_code' => $result['qr_payload'] ?? $result['qr_code'] ?? null,
                'qr_md5' => $result['qr_md5'] ?? null, 'deeplink' => $result['deeplink'] ?? null,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function verify(string $transactionId): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM payments WHERE transaction_id=? LIMIT 1");
        $stmt->execute([trim($transactionId)]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$payment) throw new RuntimeException('Payment not found.');
        if (strtolower((string)$payment['status']) === 'paid') return ['success' => true, 'status' => 'paid'];

        $providerName = strtolower((string)$payment['provider']);
        if (in_array($providerName, ['bakong', 'khqr'], true)) {
            $md5 = trim((string)($payment['qr_md5'] ?? ''));
            if ($md5 === '') throw new RuntimeException('KHQR MD5 is missing. Import docs/bakong_payment_migration.sql.');
            $provider = $this->provider('bakong');
            if (!($provider instanceof BakongProvider)) throw new RuntimeException('Bakong provider unavailable.');
            $result = $provider->checkByMd5($md5);
        } else {
            $result = $this->provider($providerName)->verifyPayment((string)$payment['transaction_id'], (float)$payment['amount'], (string)$payment['currency']);
        }

        if (($result['status'] ?? '') !== 'paid') return $result;

        if (isset($result['data']['amount']) && abs((float)$result['data']['amount'] - (float)$payment['amount']) > 0.001) {
            throw new RuntimeException('Paid amount does not match the reservation amount.');
        }
        if (isset($result['data']['currency']) && strtoupper((string)$result['data']['currency']) !== strtoupper((string)$payment['currency'])) {
            throw new RuntimeException('Paid currency does not match the reservation currency.');
        }
        $this->pdo->beginTransaction();
        try {
            /* Bank verification is not final approval. A hotel employee must
             * confirm the payment before the reservation becomes successful. */
            $this->pdo->prepare("UPDATE payments SET provider_transaction_id=? WHERE id=? AND status='pending'")
                ->execute([$result['provider_transaction_id'] ?? null, (int)$payment['id']]);
            $this->pdo->commit();
            return [
                'success' => true,
                'status' => 'pending',
                'bank_verified' => true,
                'message' => 'Payment received. Waiting for hotel confirmation.',
                'provider_transaction_id' => $result['provider_transaction_id'] ?? null,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }
}
