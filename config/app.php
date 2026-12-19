<?php
// One configuration shared by Android API and website. Keep this file private.
return [
 'host' => getenv('WE_BOOKING_DB_HOST') ?: 'localhost',
 'port' => getenv('WE_BOOKING_DB_PORT') ?: '3306',
 'database' => getenv('WE_BOOKING_DB_NAME') ?: 'hotel_management_db',
 'username' => getenv('WE_BOOKING_DB_USER') ?: 'root',
 'password' => getenv('WE_BOOKING_DB_PASSWORD') !== false ? getenv('WE_BOOKING_DB_PASSWORD') : '',
 'jwt_secret' => getenv('WE_BOOKING_JWT_SECRET') ?: trim((string)@file_get_contents(__DIR__ . '/jwt-secret.key')),
];
