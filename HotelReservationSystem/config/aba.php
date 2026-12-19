<?php

declare(strict_types=1);

return [
    'environment' => 'sandbox',

    /*
    |--------------------------------------------------------------------------
    | ABA PAYWAY CREDENTIALS
    |--------------------------------------------------------------------------
    | Fill these with the Sandbox Merchant ID and API Key sent by ABA PayWay.
    | Do NOT put your normal ABA account number here.
    */
    'merchant_id' => getenv('ABA_MERCHANT_ID') ?: 'PASTE_SANDBOX_MERCHANT_ID_HERE',
    'api_key'     => getenv('ABA_API_KEY') ?: 'PASTE_SANDBOX_API_KEY_HERE',

    /*
    |--------------------------------------------------------------------------
    | Settlement information (informational only)
    |--------------------------------------------------------------------------
    */
    'settlement_name'    => 'CHHOY SOYA',
    'settlement_account' => '005165812',

    /*
    |--------------------------------------------------------------------------
    | PayWay endpoints
    |--------------------------------------------------------------------------
    */
    'sandbox_base_url'    => 'https://checkout-sandbox.payway.com.kh',
    'production_base_url' => 'https://checkout.payway.com.kh',

    /*
    |--------------------------------------------------------------------------
    | Public HTTPS callback URL
    |--------------------------------------------------------------------------
    | localhost cannot receive callbacks from PayWay.
    */
    'callback_url' => getenv('ABA_CALLBACK_URL') ?: '',

    'timeout' => 30,
];
