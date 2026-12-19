<?php
require_once dirname(__DIR__).'/config/bootstrap.php';$u=authUser();$method=$_SERVER['REQUEST_METHOD'];
[$page,$limit,$offset]=pagination();
try{
 if($method==='GET'){$q=$pdo->prepare("SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}");$q->execute([$u->id]);$rows=$q->fetchAll();foreach($rows as &$r){$r['id']=(int)$r['id'];$r['reservation_id']=(int)($r['reservation_id']??0);}unset($r);$q=$pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL');$q->execute([$u->id]);ok(['items'=>$rows,'unread_count'=>(int)$q->fetchColumn()],'Notifications loaded');}
 if(in_array($method,['PATCH','POST'],true)){$d=body();$id=(int)($d['id']??0);$sql='UPDATE notifications SET read_at=COALESCE(read_at,NOW()) WHERE user_id=?';$p=[$u->id];if($id){$sql.=' AND id=?';$p[]=$id;}$pdo->prepare($sql)->execute($p);ok(null,'Notifications marked read');}fail('Method not allowed',405);
}catch(Throwable $e){dbError($e);}
