<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/PaymentProvider.php';

/** Generates NBC KHQR payloads and verifies them through the Bakong API. */
final class BakongProvider implements PaymentProvider
{
    private array $config;

    public function __construct()
    {
        $this->config = require dirname(__DIR__, 2) . '/config/bakong.php';
        if (!($this->config['enabled'] ?? false)) {
            throw new RuntimeException('Bakong payment is disabled.');
        }
    }

    public function createPayment(string $transactionId, float $amount, string $currency, array $metadata = []): array
    {
        $accountId = trim((string)($this->config['account_id'] ?? ''));
        if ($accountId === '' || str_starts_with($accountId, 'YOUR_')) {
            throw new RuntimeException('BAKONG account_id is missing in config/bakong.php (example: merchant@bank).');
        }

        $currency = strtoupper($currency);
        if (!in_array($currency, ['USD', 'KHR'], true)) {
            throw new RuntimeException('Bakong supports USD or KHR only.');
        }

        $amountText = $currency === 'KHR' ? (string)(int)round($amount) : number_format($amount, 2, '.', '');
        $accountInfo = $this->field('00', 'kh.gov.nbc.bakong') . $this->field('01', $accountId);
        $billNumber = substr(preg_replace('/[^A-Za-z0-9]/', '', $transactionId) ?: 'HOTEL', 0, 25);

        $payload = $this->field('00', '01')
            . $this->field('01', '12')
            . $this->field('29', $accountInfo)
            . $this->field('52', '5999')
            . $this->field('53', $currency === 'KHR' ? '116' : '840')
            . $this->field('54', $amountText)
            . $this->field('58', 'KH')
            . $this->field('59', $this->cleanText((string)($this->config['merchant_name'] ?? 'HOTEL'), 25))
            . $this->field('60', $this->cleanText((string)($this->config['merchant_city'] ?? 'PHNOM PENH'), 15))
            . $this->field('62', $this->field('01', $billNumber))
            . '6304';
        $payload .= strtoupper(str_pad(dechex($this->crc16($payload)), 4, '0', STR_PAD_LEFT));

        return [
            'success' => true,
            'qr_code' => $payload,
            'qr_payload' => $payload,
            'qr_md5' => md5($payload),
            'deeplink' => null,
            'provider_transaction_id' => null,
        ];
    }

    public function verifyPayment(string $transactionId, float $expectedAmount, string $currency): array
    {
        return $this->checkByMd5($transactionId);
    }

    public function getStatus(string $transactionId): array
    {
        return $this->checkByMd5($transactionId);
    }

    public function checkByMd5(string $md5): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/i', $md5)) {
            throw new RuntimeException('Invalid KHQR payment reference.');
        }

        $token = trim((string)($this->config['token'] ?? ''));
        $baseUrl = rtrim((string)($this->config['api_base_url'] ?? ''), '/');
        if ($token === '' || $baseUrl === '') {
            return ['success' => true, 'status' => 'pending', 'message' => 'Waiting for payment. Configure Bakong token for automatic verification.'];
        }

        $ch = curl_init($baseUrl . '/check_transaction_by_md5');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => (int)($this->config['timeout'] ?? 30),
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['md5' => $md5], JSON_THROW_ON_ERROR),
        ]);
        $body = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body === false || $curlError !== '') throw new RuntimeException('Cannot connect to Bakong API: ' . $curlError);

        if ($httpCode === 401 || $httpCode === 403) {
            throw new RuntimeException('Bakong rejected the API token (HTTP ' . $httpCode . '). Renew the production token and restart Apache.');
        }

        $response = json_decode($body, true);
        if (!is_array($response)) throw new RuntimeException('Invalid response from Bakong API (HTTP ' . $httpCode . ').');

        $responseCode = (int)($response['responseCode'] ?? -1);
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        if ($responseCode === 0 && !empty($data['hash'])) {
            $paidTo = strtolower(trim((string)($data['toAccountId'] ?? '')));
            $expectedAccount = strtolower(trim((string)($this->config['account_id'] ?? '')));
            if ($paidTo !== '' && $paidTo !== $expectedAccount) {
                throw new RuntimeException('Bakong transaction receiver does not match the configured account.');
            }
            return ['success' => true, 'status' => 'paid', 'provider_transaction_id' => (string)$data['hash'], 'data' => $data];
        }

        // A transaction not found is normal while the customer is still paying.
        if (in_array($responseCode, [1, 2, 4], true)) {
            return ['success' => true, 'status' => 'pending', 'message' => 'Waiting for payment...'];
        }

        $message = trim((string)($response['responseMessage'] ?? $response['message'] ?? ''));
        if ($httpCode >= 400 || $responseCode > 0) {
            throw new RuntimeException('Bakong verification failed' . ($message !== '' ? ': ' . $message : '.'));
        }

        return ['success' => true, 'status' => 'pending', 'message' => 'Waiting for payment...'];
    }

    private function field(string $id, string $value): string
    {
        if (strlen($value) > 99) throw new RuntimeException('KHQR field ' . $id . ' is too long.');
        return $id . str_pad((string)strlen($value), 2, '0', STR_PAD_LEFT) . $value;
    }

    private function cleanText(string $value, int $max): string
    {
        $value = strtoupper(trim(preg_replace('/[^A-Za-z0-9 .\-]/', '', $value) ?? ''));
        return substr($value !== '' ? $value : 'HOTEL', 0, $max);
    }

    private function crc16(string $data): int
    {
        $crc = 0xFFFF;
        for ($i = 0; $i < strlen($data); $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) & 0xFFFF : ($crc << 1) & 0xFFFF;
            }
        }
        return $crc;
    }
}
