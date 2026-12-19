<?php
class WbDomainError extends RuntimeException { public int $http; public function __construct(string $message,int $http=409){parent::__construct($message);$this->http=$http;} }
function wbAssert(bool $ok,string $message,int $http=409):void{if(!$ok)throw new WbDomainError($message,$http);}
function wbActor(PDO $pdo,int $id):array{$q=$pdo->prepare('SELECT id,name,email,phone,role,hotel_id,status,avatar_url,created_at FROM users WHERE id=?');$q->execute([$id]);$u=$q->fetch();wbAssert($u&&$u['status']==='active','Your account is unavailable',401);$u['id']=(int)$u['id'];$u['hotel_id']=(int)($u['hotel_id']??0);return $u;}
function wbStaff(array $u):bool{return in_array($u['role'],['admin','manager','staff'],true);}
function wbAccess(array $u,int $hotel):void{wbAssert($u['role']==='admin'||(wbStaff($u)&&$u['hotel_id']>0&&$u['hotel_id']===$hotel),'This hotel is outside your access',403);}
function wbNotify(PDO $pdo,int $uid,string $key,string $title,string $message,?int $rid=null):void{if($uid<1)return;$q=$pdo->prepare('INSERT IGNORE INTO notifications(user_id,event_key,title,message,reservation_id) VALUES(?,?,?,?,?)');$q->execute([$uid,$key,$title,$message,$rid]);}
function wbNotifyDesk(PDO $pdo,int $hotel,string $key,string $title,string $message,int $rid):void{$q=$pdo->prepare("SELECT id FROM users WHERE hotel_id=? AND role IN ('manager','staff') AND status='active'");$q->execute([$hotel]);foreach($q->fetchAll() as $u)wbNotify($pdo,(int)$u['id'],$key,$title,$message,$rid);}
function wbTransaction(PDO $pdo,callable $work):mixed{$pdo->beginTransaction();try{$result=$work();$pdo->commit();return $result;}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}}
function wbDate(string $value):DateTimeImmutable{$date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);wbAssert($date!==false&&$date->format('Y-m-d')===$value,'Use dates in YYYY-MM-DD format',422);return $date;}
function wbReservation(PDO $pdo,int $id,array $actor,bool $lock=false):array{
 $q=$pdo->prepare('SELECT r.*,rm.hotel_id,rm.room_number,rm.room_type,rm.capacity,rm.status AS room_status,h.name hotel_name,u.name guest_name,u.email guest_email,p.id payment_id,p.status provider_payment_status,p.transaction_id payment_transaction FROM reservations r JOIN rooms rm ON rm.id=r.room_id JOIN hotels h ON h.id=rm.hotel_id LEFT JOIN users u ON u.id=r.user_id LEFT JOIN payments p ON p.id=(SELECT MAX(p2.id) FROM payments p2 WHERE p2.reservation_id=r.id) WHERE r.id=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);$r=$q->fetch();wbAssert((bool)$r,'Booking not found',404);
 if(wbStaff($actor))wbAccess($actor,(int)$r['hotel_id']);else wbAssert((int)$r['user_id']===$actor['id'],'This booking is not yours',403);
 foreach(['id','user_id','room_id','hotel_id','adults','children','capacity','payment_id'] as $k)$r[$k]=(int)($r[$k]??0);$r['total_amount']=(float)$r['total_amount'];return $r;
}
function wbReservationStatus(PDO $pdo,int $id,array $actor,string $status):array{return wbTransaction($pdo,function()use($pdo,$id,$actor,$status){
 $r=wbReservation($pdo,$id,$actor,true);$old=$r['status'];if($old===$status)return $r;
 wbAssert(in_array($status,['confirmed','checked_in','checked_out','cancelled'],true),'Invalid booking transition',422);
 if(!wbStaff($actor))wbAssert($status==='cancelled'&&in_array($old,['pending','confirmed'],true),'Only pending or confirmed bookings may be cancelled',403);
 $allowed=['pending'=>['cancelled'],'confirmed'=>['checked_in','cancelled'],'checked_in'=>['checked_out'],'checked_out'=>[],'cancelled'=>[]];
 wbAssert(in_array($status,$allowed[$old]??[],true),'This status transition is not allowed');
 if($status==='checked_in'){wbAssert(!in_array($r['room_status'],['maintenance','inactive'],true),'Room is under maintenance or inactive');wbAssert($r['payment_status']==='paid','Confirm the payment before check-in');wbAssert($r['check_in']<=date('Y-m-d')&&$r['check_out']>date('Y-m-d'),'Check-in is outside the booked stay');$occupied=$pdo->prepare("SELECT id FROM reservations WHERE room_id=? AND id<>? AND status='checked_in' FOR UPDATE");$occupied->execute([$r['room_id'],$id]);wbAssert(!$occupied->fetch(),'This room is already occupied');}
 $pdo->prepare("UPDATE reservations SET status=?,payment_status=CASE WHEN ?='cancelled' AND payment_status<>'paid' THEN 'cancelled' ELSE payment_status END WHERE id=?")->execute([$status,$status,$id]);
 if($status==='cancelled')$pdo->prepare("UPDATE payments SET status='cancelled' WHERE reservation_id=? AND status='pending'")->execute([$id]);
 if($status==='checked_in')$pdo->prepare("UPDATE rooms SET status='occupied' WHERE id=? AND status NOT IN ('maintenance','inactive')")->execute([$r['room_id']]);
 if($status==='checked_out')$pdo->prepare("UPDATE rooms SET status='available' WHERE id=? AND status='occupied'")->execute([$r['room_id']]);
 wbNotify($pdo,$r['user_id'],'booking:'.$id.':'.$status,'Booking '.str_replace('_',' ',$status),'Reservation #'.$id.' is now '.str_replace('_',' ',$status).($status==='cancelled'&&$r['payment_status']==='paid'?'. Contact the hotel about any refund.':'.'),$id);
 return wbReservation($pdo,$id,$actor);
 });}
function wbConfirmPayment(PDO $pdo,int $id,array $actor,string $status='paid'):array{wbAssert(wbStaff($actor),'Only hotel staff can confirm payment',403);wbAssert(in_array($status,['paid','failed','cancelled'],true),'Invalid payment status',422);return wbTransaction($pdo,function()use($pdo,$id,$actor,$status){
 $q=$pdo->prepare('SELECT reservation_id FROM payments WHERE id=?');$q->execute([$id]);$rid=(int)$q->fetchColumn();wbAssert($rid>0,'Payment not found',404);$r=wbReservation($pdo,$rid,$actor,true);
 $q=$pdo->prepare('SELECT * FROM payments WHERE id=? FOR UPDATE');$q->execute([$id]);$p=$q->fetch();
 if($p['status']===$status)return ['payment_id'=>$id,'reservation_id'=>$rid,'payment_status'=>$r['payment_status'],'reservation_status'=>$r['status']];
 wbAssert($p['status']==='pending'&&$r['payment_status']!=='paid'&&!in_array($r['status'],['cancelled','checked_out'],true),'Payment is not eligible for confirmation');
 wbAssert(abs((float)$p['amount']-$r['total_amount'])<0.005&&$p['currency']==='USD','Payment amount does not match the booking');
 $pdo->prepare("UPDATE payments SET status=?,paid_at=CASE WHEN ?='paid' THEN NOW() ELSE NULL END WHERE id=?")->execute([$status,$status,$id]);
 $pdo->prepare("UPDATE reservations SET payment_status=?,payment_method=?,transaction_id=?,paid_at=CASE WHEN ?='paid' THEN NOW() ELSE NULL END,status=CASE WHEN ?='paid' AND status='pending' THEN 'confirmed' ELSE status END WHERE id=?")->execute([$status,$p['provider'],$p['transaction_id'],$status,$status,$rid]);
 wbNotify($pdo,$r['user_id'],'payment:'.$id.':'.$status,'Payment '.$status,'Payment for reservation #'.$rid.' is '.$status.'.',$rid);
 $r=wbReservation($pdo,$rid,$actor);return ['payment_id'=>$id,'reservation_id'=>$rid,'payment_status'=>$r['payment_status'],'reservation_status'=>$r['status']];
 });}
