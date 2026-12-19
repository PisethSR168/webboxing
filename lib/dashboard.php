<?php
declare(strict_types=1);
/** Six calendar months, database aggregates only. Paid revenue uses actual receipt date. */
function wbDashboardCharts(PDO $pdo, array $actor): array
{
    wbAssert(wbStaff($actor), 'Hotel staff access required', 403);
    $start = (new DateTimeImmutable('first day of this month'))->setTime(0,0)->modify('-5 months');
    $end = $start->modify('+6 months');
    $scope = $actor['role'] === 'admin' ? '' : ' AND rm.hotel_id=?';
    $hotel = $actor['role'] === 'admin' ? [] : [(int)$actor['hotel_id']];
    if ($actor['role'] !== 'admin') wbAssert((int)$actor['hotel_id'] > 0, 'Hotel assignment required', 403);
    $params = [$start->format('Y-m-d'), $end->format('Y-m-d'), ...$hotel];
    $q=$pdo->prepare("SELECT DATE_FORMAT(r.created_at,'%Y-%m') month,COUNT(*) bookings FROM reservations r JOIN rooms rm ON rm.id=r.room_id WHERE r.created_at>=? AND r.created_at<?".$scope." GROUP BY DATE_FORMAT(r.created_at,'%Y-%m')");
    $q->execute($params);$bookings=array_column($q->fetchAll(),'bookings','month');
    $q=$pdo->prepare("SELECT DATE_FORMAT(p.paid_at,'%Y-%m') month,SUM(p.amount) revenue FROM payments p JOIN reservations r ON r.id=p.reservation_id JOIN rooms rm ON rm.id=r.room_id WHERE p.status='paid' AND p.currency='USD' AND p.paid_at>=? AND p.paid_at<?".$scope." GROUP BY DATE_FORMAT(p.paid_at,'%Y-%m')");
    $q->execute($params);$revenue=array_column($q->fetchAll(),'revenue','month');
    $monthly=[];
    for($i=0;$i<6;$i++){$month=$start->modify('+'.$i.' months')->format('Y-m');$monthly[]=['month'=>$month,'bookings'=>(int)($bookings[$month]??0),'revenue'=>(float)($revenue[$month]??0)];}
    $q=$pdo->prepare('SELECT status,COUNT(*) total FROM rooms'.($hotel?' WHERE hotel_id=?':'').' GROUP BY status');$q->execute($hotel);$states=array_column($q->fetchAll(),'total','status');
    $rooms=[];foreach(['available','booked','occupied','maintenance','inactive'] as $status)$rooms[]=['status'=>$status,'total'=>(int)($states[$status]??0)];
    return ['monthly'=>$monthly,'room_status'=>$rooms,'currency'=>'USD','timezone'=>'Asia/Phnom_Penh'];
}
