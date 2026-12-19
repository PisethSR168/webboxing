<?php

declare(strict_types=1);

/*
 * Copy this file to config/bakong.local.php, then paste the token issued by
 * Bakong. Do not upload or commit config/bakong.local.php.
 */
return [
    'merchant_name' => 'CHHOY SOYA',
    'account_id'    => 'soya_chhoy@bkrt',
    'token'         => 'PASTE_YOUR_REAL_TOKEN_HERE',
    // Production: https://api-bakong.nbc.gov.kh/v1
    // Sandbox:    https://sit-api-bakong.nbc.gov.kh/v1
    'api_base_url'  => 'https://sit-api-bakong.nbc.gov.kh/v1',
];
