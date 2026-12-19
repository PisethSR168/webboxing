<?php
require __DIR__.'/_admin.php';require_once dirname(__DIR__,2).'/lib/room_management.php';
$id=(int)($_GET['id']??$_POST['id']??0);$actor=wbActor($pdo,(int)$_SESSION['user']['id']);$room=wbRoomScoped($pdo,$id,$actor);$error='';
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){adminVerify();try{wbRoomArchive($pdo,$id,$actor);header('Location: rooms.php?success=deleted');exit;}catch(WbDomainError $e){$error=$e->getMessage();}}
ob_start();?><section style="padding:30px"><h1>Delete room <?=ae($room['room_number'])?></h1><p>Remove this room from active inventory and remove its photo. Booking history is preserved. Complete or cancel active bookings first.</p><?php if($error):?><p role="alert"><?=ae($error)?></p><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=ae(adminCsrf())?>"><button type="submit">Delete room</button> <a href="rooms.php">Cancel</a></form></section><?php $pageContent=ob_get_clean();require dirname(__DIR__).'/includes/header-sidebar.php';
