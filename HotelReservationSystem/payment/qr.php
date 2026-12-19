<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

$transactionId =
    trim(
        (string)(
            $_GET['transaction_id'] ?? ''
        )
    );

if ($transactionId === '') {
    http_response_code(400);
    exit('Missing transaction ID.');
}

$stmt = $pdo->prepare(
    "SELECT qr_code
     FROM payments
     WHERE transaction_id = ?
     LIMIT 1"
);

$stmt->execute([
    $transactionId
]);

$payment = $stmt->fetch();

if (!$payment || empty($payment['qr_code'])) {
    http_response_code(404);
    exit('QR code not found.');
}

$qr = $payment['qr_code'];

/*
|--------------------------------------------------------------------------
| If QR is stored as data:image/png;base64,...
|--------------------------------------------------------------------------
*/

if (str_starts_with($qr, 'data:image/png;base64,')) {

    $data = substr(
        $qr,
        strlen('data:image/png;base64,')
    );

    header('Content-Type: image/png');

    echo base64_decode($data);

    exit;
}

http_response_code(404);
echo 'QR image unavailable.';