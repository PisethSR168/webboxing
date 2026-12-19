<?php
declare(strict_types=1);
require __DIR__ . '/_manager.php';

$pp = [
    'user_id'    => $managerId,
    'hotel_id'   => $managerHotelId,
    'role_label' => 'Manager',
    'csrf'       => managerCsrf(),
    'verify'     => static function (): void { managerVerifyCsrf(); },
    'start'      => static function (string $t): void { managerLayoutStart($t); },
    'end'        => static function (): void { managerLayoutEnd(); },
    'user_var'   => 'manager',
];
require dirname(__DIR__) . '/includes/panel_profile.php';
