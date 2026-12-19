<?php
require __DIR__ . '/_manager.php';
$bookingHotelId = $managerHotelId;
$bookingCsrf = managerCsrf();
$bookingVerify = static function (): void { managerVerifyCsrf(); };
$bookingEscape = static fn (mixed $value): string => me($value);
$bookingLayoutStart = static function (string $title): void { managerLayoutStart($title); };
$bookingLayoutEnd = static function (): void { managerLayoutEnd(); };
$bookingActorLabel = 'hotel manager';
require dirname(__DIR__) . '/includes/hotel_booking_create.php';
