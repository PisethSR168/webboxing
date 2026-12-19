<?php
declare(strict_types=1);

return [
    "currency" => "USD",

    /*
     * Change this only when you have the official
     * merchant configuration supplied by your bank.
     */
    "providers" => [
        "aba" => [
            "enabled" => false,
            "merchant_id" => getenv("ABA_MERCHANT_ID") ?: "",
            "api_key"     => getenv("ABA_API_KEY") ?: "",
            "secret"      => getenv("ABA_SECRET") ?: "",
            "api_url"     => getenv("ABA_API_URL") ?: "",
        ],

        "acleda" => [
            "enabled" => false,
            "merchant_id" => getenv("ACLEDA_MERCHANT_ID") ?: "",
            "api_key"     => getenv("ACLEDA_API_KEY") ?: "",
            "secret"      => getenv("ACLEDA_SECRET") ?: "",
            "api_url"     => getenv("ACLEDA_API_URL") ?: "",
        ],

        "wing" => [
            "enabled" => false,
            "merchant_id" => getenv("WING_MERCHANT_ID") ?: "",
            "api_key"     => getenv("WING_API_KEY") ?: "",
            "secret"      => getenv("WING_SECRET") ?: "",
            "api_url"     => getenv("WING_API_URL") ?: "",
        ],
    ],
];