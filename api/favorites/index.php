<?php
require_once dirname(__DIR__).'/config/bootstrap.php';$u=authUser();$method=$_SERVER['REQUEST_METHOD'];
try{
 if($method==='GET'){$q=$pdo->prepare("SELECT h.*,(SELECT MIN(price) FROM rooms WHERE hotel_id=h.id AND status NOT IN ('maintenance','inactive')) starting_price,(SELECT COUNT(*) FROM rooms WHERE hotel_id=h.id AND status='available') available_rooms FROM favorites f JOIN hotels h ON h.id=f.hotel_id WHERE f.user_id=? AND h.status='active' ORDER BY f.created_at DESC,h.id DESC");$q->execute([$u->id]);$rows=$q->fetchAll();foreach($rows as &$r){$photo=!empty($r['image'])?(string)$r['image']:(string)($r['logo_url']??'');$r['image_url']=wbMediaPath($photo,'hotels');$r['image_exists']=wbMediaExists($photo,'hotels');$r['id']=(int)$r['id'];$r['available_rooms']=(int)$r['available_rooms'];$r['starting_price']=(float)$r['starting_price'];}unset($r);ok(['items'=>$rows],'Saved hotels loaded');}
 $d=body();$hotel=(int)($d['hotel_id']??$_GET['hotel_id']??0);$q=$pdo->prepare("SELECT id FROM hotels WHERE id=? AND status='active'");$q->execute([$hotel]);if(!$q->fetch())fail('Hotel not found',404);
 if($method==='POST'){$pdo->prepare('INSERT IGNORE INTO favorites(user_id,hotel_id) VALUES(?,?)')->execute([$u->id,$hotel]);ok(null,'Hotel saved');}
 if($method==='DELETE'){$pdo->prepare('DELETE FROM favorites WHERE user_id=? AND hotel_id=?')->execute([$u->id,$hotel]);ok(null,'Hotel removed');}fail('Method not allowed',405);
}catch(Throwable $e){dbError($e);}
