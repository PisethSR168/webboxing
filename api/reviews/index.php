<?php
require_once dirname(__DIR__).'/config/bootstrap.php';$method=$_SERVER['REQUEST_METHOD'];
[$page,$limit,$offset]=pagination();
try{
 if($method==='GET'){$hotel=(int)($_GET['hotel_id']??0);$q=$pdo->prepare("SELECT v.*,u.name user_name FROM reviews v JOIN users u ON u.id=v.user_id JOIN reservations r ON r.id=v.reservation_id JOIN rooms rm ON rm.id=r.room_id WHERE rm.hotel_id=? ORDER BY v.id DESC LIMIT {$limit} OFFSET {$offset}");$q->execute([$hotel]);$rows=$q->fetchAll();foreach($rows as &$r){$r['id']=(int)$r['id'];$r['rating']=(int)$r['rating'];}unset($r);ok($rows,'Reviews loaded');}
 $u=authUser();$d=body();$rid=(int)($d['reservation_id']??0);$rating=filter_var($d['rating']??0,FILTER_VALIDATE_INT);wbAssert($rating!==false&&$rating>=1&&$rating<=5,'Choose a rating from 1 to 5',422);$comment=trim((string)($d['comment']??''));wbAssert(strlen($comment)<=4000,'Review is too long',422);
 if($method==='POST'){$q=$pdo->prepare("SELECT id FROM reservations WHERE id=? AND user_id=? AND status='checked_out'");$q->execute([$rid,$u->id]);wbAssert((bool)$q->fetch(),'Review is available after your stay is completed',403);$q=$pdo->prepare('INSERT INTO reviews(reservation_id,user_id,rating,comment) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE rating=VALUES(rating),comment=VALUES(comment)');$q->execute([$rid,$u->id,$rating,$comment]);ok(null,'Review saved');}fail('Method not allowed',405);
}catch(Throwable $e){dbError($e);}
