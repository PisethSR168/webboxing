<?php
require_once dirname(__DIR__).'/config/bootstrap.php';$u=requireRole(['admin']);$method=$_SERVER['REQUEST_METHOD'];$id=idParam();
try{
 if($method==='GET'){[$page,$limit,$offset]=pagination();$q=$pdo->query("SELECT * FROM hotels ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}");ok(['items'=>$q->fetchAll()],'Hotels loaded');}
 if($method==='DELETE'){require_once dirname(__DIR__,2).'/lib/admin_management.php';wbAdminArchive($pdo,(array)$u,'hotels',$id);ok(null,'Record removed from active use; history preserved');}
 if(!in_array($method,['POST','PATCH'],true))fail('Method not allowed',405);$d=body();$name=trim((string)($d['name']??''));wbAssert(mb_strlen($name)>=2&&mb_strlen($name)<=150,'Enter a hotel name (2–150 characters)',422);$status=requireAllowedValue((string)($d['status']??'active'),['active','inactive'],'hotel status');
 $previousEmail=null;
 if($method==='PATCH'){$q=$pdo->prepare('SELECT email FROM hotels WHERE id=?');$q->execute([$id]);$existing=$q->fetch();wbAssert((bool)$existing,'Hotel not found',404);$previousEmail=$existing['email'];}
 $email=array_key_exists('email',$d)?stringOrNull($d['email'],150):$previousEmail;
 if($email!==null)wbAssert((bool)filter_var($email,FILTER_VALIDATE_EMAIL),'Enter a valid hotel email',422);
 $values=[$name,stringOrNull($d['city']??null,100),stringOrNull($d['address']??null,255),$email,stringOrNull($d['phone']??null,30),stringOrNull($d['description']??null,10000),stringOrNull($d['image']??null,255),$status];
 if($method==='POST'){$pdo->prepare('INSERT INTO hotels(name,city,address,email,phone,description,image,status) VALUES(?,?,?,?,?,?,?,?)')->execute($values);$id=(int)$pdo->lastInsertId();}
 else{$q=$pdo->prepare('SELECT id FROM hotels WHERE id=?');$q->execute([$id]);wbAssert((bool)$q->fetch(),'Hotel not found',404);$values[]=$id;$pdo->prepare('UPDATE hotels SET name=?,city=?,address=?,email=?,phone=?,description=?,image=?,status=? WHERE id=?')->execute($values);}
 ok(['id'=>$id],'Hotel saved');
}catch(Throwable $e){dbError($e);}
