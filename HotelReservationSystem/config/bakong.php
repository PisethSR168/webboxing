<?php

declare(strict_types=1);

/*
 * Keep credentials in config/bakong.local.php (which must not be committed),
 * or in Apache's BAKONG_API_TOKEN environment variable.  The local file wins
 * so it also works in a standard XAMPP installation without SetEnv.
 */
$localConfigPath = __DIR__ . '/bakong.local.php';
$localConfig = is_file($localConfigPath) ? require $localConfigPath : [];

if (!is_array($localConfig)) {
    throw new RuntimeException('config/bakong.local.php must return an array.');
}

$environmentToken = trim((string)(getenv('BAKONG_API_TOKEN') ?: ''));
$localToken = trim((string)($localConfig['token'] ?? ''));

return array_replace([

    'enabled' => true,

    'merchant_name' => 'CHHOY SOYA',

    'bank' => 'WING',

    'account_information' => '05191689',

    'merchant_city' => 'PHNOM PENH',

    // Bakong Account ID registered with WING
    'account_id' => 'soya_chhoy@bkrt',

    // Do not paste a real token into this tracked file.
    // Place it in config/bakong.local.php or Apache SetEnv BAKONG_API_TOKEN.
    'token' => $localToken !== '' ? $localToken : $environmentToken,

    // Production: https://api-bakong.nbc.gov.kh/v1
    // Sandbox:    https://sit-api-bakong.nbc.gov.kh/v1
    'api_base_url' => 'https://api-bakong.nbc.gov.kh/v1',

    'timeout' => 30,

    'development_mode' => false,
], $localConfig);