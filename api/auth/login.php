<?php
require_once dirname(__DIR__).'/config/bootstrap.php';
if($_SERVER['REQUEST_METHOD']!=='POST')fail('Only POST is allowed',405);
$d=body();$email=strtolower(trim((string)($d['email']??'')));$password=(string)($d['password']??'');
if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)>128||$password==='')fail('Enter a valid email and password',422);
$key=hash('sha256',($_SERVER['REMOTE_ADDR']??'').'|'.$email);
try{
 $pdo->prepare("INSERT INTO login_limits(key_hash,attempts,window_started) VALUES(?,0,NOW()) ON DUPLICATE KEY UPDATE attempts=IF(window_started<DATE_SUB(NOW(),INTERVAL 15 MINUTE),0,attempts),window_started=IF(window_started<DATE_SUB(NOW(),INTERVAL 15 MINUTE),NOW(),window_started)")->execute([$key]);
 $pdo->prepare('UPDATE login_limits SET attempts=attempts+1 WHERE key_hash=?')->execute([$key]);
 $q=$pdo->prepare('SELECT attempts FROM login_limits WHERE key_hash=?');$q->execute([$key]);if((int)$q->fetchColumn()>10)fail('Too many attempts. Retry after 15 minutes.',429);
 $q=$pdo->prepare("SELECT * FROM users WHERE email=? AND status='active'");$q->execute([$email]);$u=$q->fetch();
 if(!$u||!password_verify($password,$u['password']))fail('Invalid email or password',401);
 $user=wbActor($pdo,(int)$u['id']);$token=generateJWT($user);
 $pdo->prepare('DELETE FROM api_sessions WHERE expires_at<NOW()')->execute();
 $pdo->prepare('INSERT INTO api_sessions(token_hash,user_id,expires_at) VALUES(?,?,FROM_UNIXTIME(?))')->execute([hash('sha256',$token),$user['id'],time()+JWT_EXPIRE_SECONDS]);
 $pdo->prepare('DELETE FROM login_limits WHERE key_hash=?')->execute([$key]);
 respond(['success'=>true,'message'=>'Login successful','token'=>$token,'data'=>$user]);
}catch(Throwable $e){dbError($e);}
