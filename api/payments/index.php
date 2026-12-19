<?php
require_once dirname(__DIR__).'/config/bootstrap.php';$u=(array)authUser();$method=$_SERVER['REQUEST_METHOD'];$id=idParam();
[$page,$limit,$offset]=pagination();
try{
 if($method==='GET'){
  $where=[];$p=[];if(!wbStaff($u)||($_GET['mine']??'')==='1'){$where[]='r.user_id=?';$p[]=$u['id'];}elseif($u['role']!=='admin'){$where[]='rm.hotel_id=?';$p[]=$u['hotel_id'];}
  if($id){$where[]='p.id=?';$p[]=$id;}if((int)($_GET['reservation_id']??0)>0){$where[]='p.reservation_id=?';$p[]=(int)$_GET['reservation_id'];}
  if(!empty($_GET['status'])){$where[]='p.status=?';$p[]=requireAllowedValue((string)$_GET['status'],['pending','paid','failed','expired','cancelled'],'payment status');}
  $q=$pdo->prepare('SELECT p.*,r.user_id,r.status reservation_status,r.payment_status,rm.room_number,h.name hotel_name,u.name guest_name FROM payments p JOIN reservations r ON r.id=p.reservation_id JOIN rooms rm ON rm.id=r.room_id JOIN hotels h ON h.id=rm.hotel_id LEFT JOIN users u ON u.id=r.user_id'.($where?' WHERE '.implode(' AND ',$where):'')." ORDER BY p.id DESC LIMIT {$limit} OFFSET {$offset}");$q->execute($p);$rows=$q->fetchAll();foreach($rows as &$r){$r['id']=(int)$r['id'];$r['reservation_id']=(int)$r['reservation_id'];$r['amount']=(float)$r['amount'];$r['payment_method']=$r['provider'];}unset($r);if($id&&!$rows)fail('Payment not found',404);ok($id?$rows[0]:['items'=>$rows],'Payments loaded');
 }
 $d=body();
 if($method==='POST'){
  $rid=(int)($d['reservation_id']??0);$bank=requireAllowedValue((string)($d['payment_method']??$d['provider']??''),['aba','acleda','wing','cash'],'bank');$last=preg_replace('/[\s-]+/','',(string)($d['account_number']??''));
  wbAssert(!isset($d['card_number'])&&!isset($d['cvv']),'Do not send full card details',422);wbAssert($bank==='cash'||preg_match('/^[0-9]{6,20}$/D',(string)$last),'Enter your bank account number (6 to 20 digits)',422);wbAssert(($d['currency']??'USD')==='USD','Only USD is supported',422);
  $result=wbTransaction($pdo,function()use($pdo,$u,$rid,$bank,$last,$d){$r=wbReservation($pdo,$rid,$u,true);wbAssert(!in_array($r['status'],['cancelled','checked_out'],true)&&$r['payment_status']!=='paid','This booking cannot accept payment');
   wbAssert(isset($d['amount'])&&is_numeric($d['amount'])&&is_finite((float)$d['amount'])&&(float)$d['amount']>0&&abs((float)$d['amount']-$r['total_amount'])<0.005,'Enter the exact booking total',422);
   $q=$pdo->prepare("SELECT * FROM payments WHERE reservation_id=? AND status='pending' ORDER BY id DESC LIMIT 1");$q->execute([$rid]);if($p=$q->fetch())return $p;
   $transaction='WB-'.$rid.'-'.strtoupper(bin2hex(random_bytes(6)));$q=$pdo->prepare("INSERT INTO payments(reservation_id,transaction_id,amount,currency,provider,account_number,status) VALUES(?,?,?,'USD',?,?,'pending')");$q->execute([$rid,$transaction,$r['total_amount'],$bank,$last?:null]);$id=(int)$pdo->lastInsertId();
   $pdo->prepare("UPDATE reservations SET payment_status='pending',payment_method=?,transaction_id=? WHERE id=?")->execute([$bank,$transaction,$rid]);wbNotifyDesk($pdo,$r['hotel_id'],'desk:payment:'.$id,'Payment review needed','Verify bank payment for reservation #'.$rid.'.',$rid);
   return ['id'=>$id,'reservation_id'=>$rid,'transaction_id'=>$transaction,'amount'=>$r['total_amount'],'currency'=>'USD','provider'=>$bank,'status'=>'pending'];
  });$result['id']=(int)$result['id'];$result['reservation_id']=(int)$result['reservation_id'];$result['amount']=(float)$result['amount'];ok($result,'Payment awaiting hotel review',201);
 }
 if(in_array($method,['PATCH','PUT'],true)){ok(wbConfirmPayment($pdo,$id,$u,($d['status']??'')==='success'?'paid':(string)($d['status']??'')),'Payment updated');}
 fail('Method not allowed',405);
}catch(Throwable $e){dbError($e);}
