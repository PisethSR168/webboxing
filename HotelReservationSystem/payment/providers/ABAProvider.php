<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/PaymentProvider.php';

final class ABAProvider implements PaymentProvider
{
    private array $config;

    public function __construct()
    {
        $this->config = require dirname(__DIR__, 2) . '/config/aba.php';

        $merchantId = trim((string)($this->config['merchant_id'] ?? ''));
        $apiKey = trim((string)($this->config['api_key'] ?? ''));

        if (
            $merchantId === ''
            || $merchantId === 'PASTE_SANDBOX_MERCHANT_ID_HERE'
        ) {
            throw new RuntimeException(
                'ABA Merchant ID is not configured. Open config/aba.php and paste your Sandbox Merchant ID.'
            );
        }

        if (
            $apiKey === ''
            || $apiKey === 'PASTE_SANDBOX_API_KEY_HERE'
        ) {
            throw new RuntimeException(
                'ABA API Key is not configured. Open config/aba.php and paste your Sandbox API Key.'
            );
        }
    }

    private function baseUrl(): string
    {
        $production =
            strtolower((string)($this->config['environment'] ?? 'sandbox'))
            === 'production';

        return rtrim(
            (string)$this->config[
                $production
                    ? 'production_base_url'
                    : 'sandbox_base_url'
            ],
            '/'
        );
    }

    private function reqTime(): string
    {
        return date('YmdHis');
    }

    private function makeHash(array $values): string
    {
        $raw = '';

        foreach ($values as $value) {
            $raw .= (string)($value ?? '');
        }

        return base64_encode(
            hash_hmac(
                'sha512',
                $raw,
                (string)$this->config['api_key'],
                true
            )
        );
    }

    public function createPayment(
        string $transactionId,
        float $amount,
        string $currency,
        array $metadata = []
    ): array {
        $currency = strtoupper(trim($currency));

        if (!in_array($currency, ['USD', 'KHR'], true)) {
            throw new RuntimeException('ABA PayWay supports USD or KHR.');
        }

        if ($amount <= 0) {
            throw new RuntimeException('Invalid payment amount.');
        }

        $reqTime = $this->reqTime();
        $merchantId = (string)$this->config['merchant_id'];

        $firstName = (string)($metadata['first_name'] ?? 'Hotel');
        $lastName  = (string)($metadata['last_name'] ?? 'Guest');
        $email     = (string)($metadata['email'] ?? '');
        $phone     = (string)($metadata['phone'] ?? '');

        $items = base64_encode(
            json_encode([
                [
                    'name' => (string)($metadata['item_name'] ?? 'Hotel Reservation'),
                    'quantity' => 1,
                    'price' => number_format($amount, 2, '.', ''),
                ]
            ], JSON_UNESCAPED_SLASHES)
        );

        $callbackUrl = trim((string)($this->config['callback_url'] ?? ''));
        $callbackEncoded = $callbackUrl !== ''
            ? base64_encode($callbackUrl)
            : null;

        $purchaseType = 'purchase';
        $paymentOption = 'abapay_khqr';
        $lifetime = 10;
        $qrImageTemplate = 'template3_color';
        $formattedAmount = number_format($amount, 2, '.', '');

        /*
        |--------------------------------------------------------------------------
        | IMPORTANT
        |--------------------------------------------------------------------------
        | This hash order follows the field order used by the current QR API
        | request. Confirm it against the exact PayWay API reference associated
        | with your merchant account before production.
        */
        $hash = $this->makeHash([
            $reqTime,
            $merchantId,
            $transactionId,
            $firstName,
            $lastName,
            $email,
            $phone,
            $formattedAmount,
            $purchaseType,
            $paymentOption,
            $items,
            $currency,
            $callbackEncoded,
            '',
            '',
            '',
            '',
            $lifetime,
            $qrImageTemplate,
        ]);

        $payload = [
            'req_time' => $reqTime,
            'merchant_id' => $merchantId,
            'tran_id' => $transactionId,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'phone' => $phone,
            'amount' => (float)$formattedAmount,
            'purchase_type' => $purchaseType,
            'payment_option' => $paymentOption,
            'items' => $items,
            'currency' => $currency,
            'callback_url' => $callbackEncoded,
            'return_deeplink' => null,
            'custom_fields' => null,
            'return_params' => null,
            'payout' => null,
            'lifetime' => $lifetime,
            'qr_image_template' => $qrImageTemplate,
            'hash' => $hash,
        ];

        $response = $this->postJson(
            $this->baseUrl() . '/api/payment-gateway/v1/payments/generate-qr',
            $payload
        );

        $code = (string)($response['status']['code'] ?? '');

        if (!in_array($code, ['0', '00'], true)) {
            throw new RuntimeException(
                'ABA PayWay: '
                . (string)($response['status']['message'] ?? 'Unable to generate QR.')
            );
        }

        $qrImage = trim((string)($response['qrImage'] ?? ''));
        $qrString = trim((string)($response['qrString'] ?? ''));

        if ($qrImage === '' || $qrString === '') {
            throw new RuntimeException('ABA PayWay returned an empty QR.');
        }

        return [
            'success' => true,
            'transaction_id' => $transactionId,
            'amount' => $amount,
            'currency' => $currency,
            'qr_code' => $qrImage,
            'qr_payload' => $qrString,
            'deeplink' => $response['abapay_deeplink'] ?? null,
            'provider_transaction_id' => null,
            'status' => 'pending',
        ];
    }

    public function verifyPayment(
        string $transactionId,
        float $expectedAmount,
        string $currency
    ): array {
        $reqTime = $this->reqTime();
        $merchantId = (string)$this->config['merchant_id'];

        $hash = $this->makeHash([
            $reqTime,
            $merchantId,
            $transactionId,
        ]);

        $response = $this->postJson(
            $this->baseUrl() . '/api/payment-gateway/v1/payments/check-transaction-2',
            [
                'req_time' => $reqTime,
                'merchant_id' => $merchantId,
                'tran_id' => $transactionId,
                'hash' => $hash,
            ]
        );

        $apiCode = (string)($response['status']['code'] ?? '');
        $paymentStatus = strtoupper((string)($response['data']['payment_status'] ?? ''));
        $paymentStatusCode = (string)($response['data']['payment_status_code'] ?? '');

        if (
            $apiCode === '00'
            && (
                $paymentStatus === 'APPROVED'
                || $paymentStatusCode === '0'
            )
        ) {
            $paidAmount = (float)($response['data']['total_amount'] ?? 0);
            $paidCurrency = strtoupper((string)($response['data']['payment_currency'] ?? ''));

            if (abs($paidAmount - $expectedAmount) > 0.01) {
                throw new RuntimeException('ABA amount does not match reservation amount.');
            }

            if ($paidCurrency !== '' && $paidCurrency !== strtoupper($currency)) {
                throw new RuntimeException('ABA currency does not match reservation currency.');
            }

            return [
                'success' => true,
                'status' => 'paid',
                'provider_transaction_id' => $response['data']['apv'] ?? null,
            ];
        }

        return [
            'success' => false,
            'status' => 'pending',
            'message' => $paymentStatus !== ''
                ? $paymentStatus
                : (string)($response['status']['message'] ?? 'Waiting for payment.'),
        ];
    }

    public function getStatus(string $transactionId): array
    {
        return [
            'success' => true,
            'transaction_id' => $transactionId,
            'status' => 'pending',
        ];
    }

    private function postJson(string $url, array $payload): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP cURL extension is not enabled.');
        }

        $ch = curl_init($url);

        if ($ch === false) {
            throw new RuntimeException('Unable to initialize cURL.');
        }

        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => (int)($this->config['timeout'] ?? 30),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_POSTFIELDS => $json,
        ]);

        $body = curl_exec($ch);

        if ($body === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('ABA connection error: ' . $error);
        }

        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = json_decode($body, true);

        if (!is_array($decoded)) {
            throw new RuntimeException(
                'ABA returned invalid JSON. HTTP '
                . $http
                . ': '
                . substr($body, 0, 300)
            );
        }

        return $decoded;
    }
}
