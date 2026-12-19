<?php
require_once dirname(__DIR__).'/config/bootstrap.php';$u=(array)authUser();$method=$_SERVER['REQUEST_METHOD'];$id=idParam();
[$page,$limit,$offset]=pagination();
try{
 if($method==='GET'){
  if($id)ok(wbReservation($pdo,$id,$u),'Booking loaded');
  $where=[];$params=[];$mine=($_GET['mine']??'')==='1';
  if(!wbStaff($u)||$mine){$where[]='r.user_id=?';$params[]=$u['id'];}elseif($u['role']!=='admin'){$where[]='rm.hotel_id=?';$params[]=$u['hotel_id'];}
  if(!empty($_GET['status'])){$where[]='r.status=?';$params[]=requireAllowedValue((string)$_GET['status'],['pending','confirmed','checked_in','checked_out','cancelled'],'status');}
  $q=$pdo->prepare('SELECT r.*,rm.hotel_id,rm.room_number,rm.room_type,rm.image room_image,h.name hotel_name,h.image hotel_image,h.logo_url hotel_logo_url,u.name guest_name,p.id payment_id,p.status provider_payment_status FROM reservations r JOIN rooms rm ON rm.id=r.room_id JOIN hotels h ON h.id=rm.hotel_id LEFT JOIN users u ON u.id=r.user_id LEFT JOIN payments p ON p.id=(SELECT MAX(x.id) FROM payments x WHERE x.reservation_id=r.id)'.($where?' WHERE '.implode(' AND ',$where):'')." ORDER BY r.id DESC LIMIT {$limit} OFFSET {$offset}");$q->execute($params);$rows=$q->fetchAll();foreach($rows as &$r){foreach(['id','user_id','room_id','hotel_id','adults','children','payment_id'] as $k)$r[$k]=(int)($r[$k]??0);$r['total_amount']=(float)$r['total_amount'];foreach(['room_image','hotel_image','hotel_logo_url'] as $m)$r[$m]=trim((string)($r[$m]??''));}unset($r);ok($rows,'Bookings loaded');
 }
 $d=body();
 if($method==='POST'){
  $rid=(int)($d['room_id']??0);$in=wbDate((string)($d['check_in']??''));$out=wbDate((string)($d['check_out']??''));$adults=filter_var($d['adults']??0,FILTER_VALIDATE_INT);$children=filter_var($d['children']??0,FILTER_VALIDATE_INT);
  wbAssert($out>$in&&$in>=new DateTimeImmutable('today'),'Choose valid current or future stay dates',422);wbAssert($adults!==false&&$children!==false&&$adults>=1&&$children>=0&&$adults+$children<=255,'Enter valid guest counts',422);wbAssert($out->diff($in)->days<=365,'A stay may not exceed 365 nights',422);
  $key=(string)($d['request_key']??'');wbAssert($key===''||preg_match('/^[a-zA-Z0-9_-]{16,80}$/D',$key),'Invalid booking request key',422);
  $result=wbTransaction($pdo,function()use($pdo,$u,$rid,$in,$out,$adults,$children,$d,$key){
   // Serialize repeat requests for the same signed-in user before room/date checks.
   $q=$pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');$q->execute([$u['id']]);
   if($key!==''){$q=$pdo->prepare('SELECT reservation_id FROM booking_requests WHERE user_id=? AND request_key=?');$q->execute([$u['id'],$key]);if($id=(int)$q->fetchColumn()){$existing=wbReservation($pdo,$id,$u);wbAssert($existing['room_id']===$rid&&$existing['check_in']===$in->format('Y-m-d')&&$existing['check_out']===$out->format('Y-m-d')&&$existing['adults']===$adults&&$existing['children']===$children&&trim((string)($existing['notes']??''))===trim((string)($d['notes']??'')),'This request was already submitted with different details. Open My Bookings before creating a new booking.');return $existing;}}
   $q=$pdo->prepare("SELECT r.* FROM rooms r JOIN hotels h ON h.id=r.hotel_id WHERE r.id=? AND r.status NOT IN ('maintenance','inactive') AND h.status='active' FOR UPDATE");$q->execute([$rid]);$room=$q->fetch();wbAssert((bool)$room,'Room unavailable');wbAssert($adults+$children<=(int)$room['capacity'],'Guest count exceeds room capacity',422);
   $q=$pdo->prepare("SELECT id FROM reservations WHERE room_id=? AND status IN ('pending','confirmed','checked_in') AND check_in<? AND check_out>? LIMIT 1");$q->execute([$rid,$out->format('Y-m-d'),$in->format('Y-m-d')]);wbAssert(!$q->fetch(),'This room is booked for the selected dates');
   $nights=(int)$in->diff($out)->days;$total=round((float)$room['price']*$nights,2);wbAssert($total>0,'The room price must be configured by the hotel',422);
   $notes=trim((string)($d['notes']??''));wbAssert(strlen($notes)<=4000,'Special requests are too long',422);
   $q=$pdo->prepare("INSERT INTO reservations(user_id,room_id,check_in,check_out,adults,children,total_amount,notes,status,payment_status) VALUES(?,?,?,?,?,?,?,?,'pending','unpaid')");$q->execute([$u['id'],$rid,$in->format('Y-m-d'),$out->format('Y-m-d'),$adults,$children,$total,$notes]);$id=(int)$pdo->lastInsertId();
   if($key!=='')$pdo->prepare('INSERT INTO booking_requests(user_id,request_key,reservation_id) VALUES(?,?,?)')->execute([$u['id'],$key,$id]);
   wbNotify($pdo,$u['id'],'booking:'.$id.':pending','Booking submitted','Reservation #'.$id.' is waiting for payment review.',$id);wbNotifyDesk($pdo,(int)$room['hotel_id'],'desk:booking:'.$id,'New booking','Reservation #'.$id.' has been submitted.',$id);
   return wbReservation($pdo,$id,$u);
  });ok($result,'Booking created',201);
 }
 if(in_array($method,['PATCH','PUT','DELETE'],true)){wbAssert($id>0,'Booking ID is required',422);ok(wbReservationStatus($pdo,$id,$u,$method==='DELETE'?'cancelled':(string)($d['status']??'')),'Booking updated');}
 fail('Method not allowed',405);
}catch(Throwable $e){dbError($e);}
