<?php
require __DIR__ . '/_staff.php';
$bookingHotelId = $staffHotelId;
$bookingCsrf = staffCsrf();
$bookingVerify = static function (): void { staffVerify(); };
$bookingEscape = static fn (mixed $value): string => se($value);
$bookingLayoutStart = static function (string $title): void { staffStart($title); };
$bookingLayoutEnd = static function (): void { staffEnd(); };
$bookingActorLabel = 'hotel staff';
require dirname(__DIR__) . '/includes/hotel_booking_create.php';
