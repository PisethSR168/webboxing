<?php
declare(strict_types=1);
require dirname(__DIR__).'/lib/media.php';
$cases = [
 ['room_a.jpg','rooms','rooms/room_a.jpg'],
 ['uploads/rooms/a.jpg','rooms','rooms/a.jpg'],
 ['/we-booking/HotelReservationSystem/uploads/rooms/a.jpg','rooms','rooms/a.jpg'],
 ['../HotelReservationSystem/uploads/hotels/a.png','hotels','hotels/a.png'],
 ['rooms/房间 1.jpg','rooms','rooms/房间 1.jpg'],
 ['null','rooms',''],['rooms/../config.php','rooms',''],
 ['rooms/%2e%2e/config.php','rooms',''],['bad/a.jpg','rooms',''],
 ['https://example.com/a.jpg','rooms','https://example.com/a.jpg'],
 ['https://user:pass@example.com/a.jpg','rooms',''],
];
foreach($cases as [$input,$kind,$expected]) {
 if(wbMediaPath($input,$kind)!==$expected)throw new RuntimeException('Media normalization failed: '.$input);
}
if(wbMediaExists('room_9f75435efb3e772f7ceb0384fddf438f.png','rooms')!==true)throw new RuntimeException('Supplied room photo missing');
if(wbMediaExists('room_6f5015e600d7448cd2a0.png','rooms')!==false)throw new RuntimeException('Missing photo not detected');
if(wbMediaExists('https://example.com/a.jpg','rooms')!==null)throw new RuntimeException('External photo incorrectly checked');
echo 'Media checks passed: '.(count($cases)+3).PHP_EOL;
