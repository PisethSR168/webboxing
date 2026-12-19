<?php
require_once dirname(__DIR__).'/config/bootstrap.php';$u=(array)requireRole(['admin','manager']);$method=$_SERVER['REQUEST_METHOD'];$id=idParam();
try{
 if($method==='GET'){
  [$page,$limit,$offset]=pagination();$q=$pdo->prepare('SELECT id,name,email,phone,role,hotel_id,status,created_at FROM users'.($u['role']==='manager'?" WHERE hotel_id=? AND role='staff'":'')." ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}");$q->execute($u['role']==='manager'?[$u['hotel_id']]:[]);ok(['items'=>$q->fetchAll()],'Accounts loaded');
 }
 if($method==='DELETE'){require_once dirname(__DIR__,2).'/lib/admin_management.php';wbAdminArchive($pdo,(array)$u,'users',$id);ok(null,'Record removed from active use; history preserved');}
 if(!in_array($method,['POST','PATCH'],true))fail('Method not allowed',405);$d=body();$target=null;
 if($method==='PATCH'){$q=$pdo->prepare('SELECT * FROM users WHERE id=?');$q->execute([$id]);$target=$q->fetch();wbAssert((bool)$target,'Account not found',404);if($u['role']==='manager')wbAssert($target['role']==='staff'&&(int)$target['hotel_id']===$u['hotel_id'],'This account is outside your access',403);}
 $name=trim((string)($d['name']??$target['name']??''));$email=strtolower(trim((string)($d['email']??$target['email']??'')));$role=$u['role']==='manager'?'staff':requireAllowedValue((string)($d['role']??$target['role']??'user'),['admin','manager','staff','user'],'role');$hotel=$u['role']==='manager'?$u['hotel_id']:(int)($d['hotel_id']??$target['hotel_id']??0);$status=requireAllowedValue((string)($d['status']??$target['status']??'active'),['active','inactive'],'account status');
 wbAssert(mb_strlen($name)>=2&&mb_strlen($name)<=100&&filter_var($email,FILTER_VALIDATE_EMAIL)&&strlen($email)<=150,'Enter a valid name and email',422);
 wbAssert($id!==$u['id']||($status==='active'&&$role===$u['role']),'You cannot disable or change your own administrative role',422);
 if(in_array($role,['manager','staff'],true)){wbAssert($hotel>0,'Assign a hotel to this account',422);$q=$pdo->prepare('SELECT id FROM hotels WHERE id=?');$q->execute([$hotel]);wbAssert((bool)$q->fetch(),'Hotel not found',422);}else $hotel=null;
 $password=(string)($d['password']??'');if($method==='POST'||$password!=='')wbAssert(strlen($password)>=12&&strlen($password)<=72,'Password must contain 12–72 bytes',422);
 if($method==='POST'){$q=$pdo->prepare('INSERT INTO users(name,email,password,role,hotel_id,status) VALUES(?,?,?,?,?,?)');$q->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT),$role,$hotel,$status]);$id=(int)$pdo->lastInsertId();}
 else{$pdo->prepare('UPDATE users SET name=?,email=?,role=?,hotel_id=?,status=? WHERE id=?')->execute([$name,$email,$role,$hotel,$status,$id]);if($password!=='')$pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$id]);if($password!==''||$status==='inactive')$pdo->prepare('DELETE FROM api_sessions WHERE user_id=?')->execute([$id]);}
 ok(['id'=>$id],'Account saved');
}catch(Throwable $e){if($e instanceof PDOException&&$e->getCode()==='23000')fail('This email address is already in use',409);dbError($e);}
