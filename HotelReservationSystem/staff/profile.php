<?php
declare(strict_types=1);
require __DIR__ . '/_staff.php';

$pp = [
    'user_id'    => (int)$staff['id'],
    'hotel_id'   => $staffHotelId,
    'role_label' => 'Staff',
    'csrf'       => staffCsrf(),
    'verify'     => static function (): void { staffVerify(); },
    'start'      => static function (string $t): void { staffStart($t); },
    'end'        => static function (): void { staffEnd(); },
    'user_var'   => 'staff',
];
require dirname(__DIR__) . '/includes/panel_profile.php';
