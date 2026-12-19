<?php

declare(strict_types=1);

/*
 * Compatibility entry point.
 * Existing protected pages redirect to auth/login.php while the login UI lives
 * in auth/index.php. Keeping this small loader fixes every legacy redirect.
 */
require __DIR__ . '/index.php';
