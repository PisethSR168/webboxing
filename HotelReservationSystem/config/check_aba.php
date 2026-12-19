<?php

declare(strict_types=1);

$config = require __DIR__ . '/aba.php';

header('Content-Type: text/plain; charset=utf-8');

$merchant = trim((string)($config['merchant_id'] ?? ''));
$key = trim((string)($config['api_key'] ?? ''));

echo "ABA PayWay configuration check\n";
echo "==============================\n\n";

echo "Environment: " . ($config['environment'] ?? 'sandbox') . "\n";
echo "Settlement name: " . ($config['settlement_name'] ?? '') . "\n";
echo "Settlement account: " . ($config['settlement_account'] ?? '') . "\n\n";

echo "Merchant ID: ";
echo ($merchant !== '' && $merchant !== 'PASTE_SANDBOX_MERCHANT_ID_HERE')
    ? "CONFIGURED\n"
    : "MISSING\n";

echo "API Key: ";
echo ($key !== '' && $key !== 'PASTE_SANDBOX_API_KEY_HERE')
    ? "CONFIGURED\n"
    : "MISSING\n";

echo "\nDo not use settlement account 005165812 as Merchant ID.\n";
