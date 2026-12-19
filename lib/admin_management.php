<?php
declare(strict_types=1);
/** Delete from active inventory without destroying linked booking/payment history. */
function wbAdminArchive(PDO $pdo,array $actor,string $kind,int $id):void {
 wbAssert($actor['role']==='admin','Admin access required',403);wbAssert($id>0,'Valid id required',422);
 wbTransaction($pdo,function()use($pdo,$actor,$kind,$id){
  if($kind==='users'){
   wbAssert($id!==(int)$actor['id'],'You cannot delete your own account',409);
   $q=$pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');$q->execute([$id]);wbAssert((bool)$q->fetch(),'Account not found',404);
   $pdo->prepare("UPDATE users SET status='inactive' WHERE id=?")->execute([$id]);$pdo->prepare('DELETE FROM api_sessions WHERE user_id=?')->execute([$id]);
  }elseif($kind==='hotels'){
   $q=$pdo->prepare('SELECT id FROM hotels WHERE id=? FOR UPDATE');$q->execute([$id]);wbAssert((bool)$q->fetch(),'Hotel not found',404);
   // Lock the same room rows that reservation creation locks.
   $q=$pdo->prepare('SELECT id FROM rooms WHERE hotel_id=? ORDER BY id FOR UPDATE');$q->execute([$id]);$q->fetchAll();
   $q=$pdo->prepare("SELECT COUNT(*) FROM reservations r JOIN rooms rm ON rm.id=r.room_id WHERE rm.hotel_id=? AND r.status IN ('pending','confirmed','checked_in')");$q->execute([$id]);wbAssert((int)$q->fetchColumn()===0,'Complete or cancel active bookings before deleting this hotel',409);
   $pdo->prepare("UPDATE hotels SET status='inactive' WHERE id=?")->execute([$id]);
  }else throw new WbDomainError('Unsupported admin module',422);
 });
}
