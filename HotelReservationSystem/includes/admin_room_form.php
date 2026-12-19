<?php
declare(strict_types=1);
if(!isset($adminRoomMode)){http_response_code(403);exit;}
require_once dirname(__DIR__,2).'/lib/room_management.php';
require_once dirname(__DIR__,2).'/lib/media.php';
$actor=wbActor($pdo,(int)$_SESSION['user']['id']);wbAssert($actor['role']==='admin','Admin access required',403);
$id=$adminRoomMode==='edit'?(int)($_GET['id']??$_POST['id']??0):0;
$room=['hotel_id'=>(int)($_GET['hotel_id']??0),'room_number'=>'','room_type'=>'Standard','price'=>0,'capacity'=>1,'status'=>'available','description'=>'','image'=>''];
if($adminRoomMode==='edit'){$room=wbRoomScoped($pdo,$id,$actor);}
$hotels=$pdo->query('SELECT id,name FROM hotels ORDER BY name')->fetchAll();$error='';$newImage=null;
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 adminVerify();
 try{
  $data=['hotel_id'=>(int)($_POST['hotel_id']??0),'room_number'=>trim((string)($_POST['room_number']??'')),'room_type'=>trim((string)($_POST['room_type']??'')),'description'=>trim((string)($_POST['description']??'')),'status'=>(string)($_POST['status']??'available')];
  $data['price']=filter_var($_POST['price']??null,FILTER_VALIDATE_FLOAT);$data['capacity']=filter_var($_POST['capacity']??null,FILTER_VALIDATE_INT);
  $room=array_merge($room,$data);
  wbAssert($data['hotel_id']>0&&$data['room_number']!==''&&mb_strlen($data['room_number'])<=50&&$data['room_type']!==''&&mb_strlen($data['room_type'])<=100,'Choose a hotel and enter a valid room number and type',422);
  wbAssert($data['price']!==false&&is_finite((float)$data['price'])&&$data['price']>=0&&$data['capacity']!==false&&$data['capacity']>=1&&$data['capacity']<=255,'Enter valid price and capacity (1–255)',422);
  wbAssert(mb_strlen($data['description'])<=10000,'Description is too long',422);
  wbAssert(in_array($data['status'],['available','booked','occupied','maintenance','inactive'],true),'Invalid room status',422);
  $newImage=wbRoomUploadPhoto($_FILES['image']??[]);
  $old=wbTransaction($pdo,function()use($pdo,$id,$data,$actor,$newImage){
   $current=$id?wbRoomScoped($pdo,$id,$actor,true):null;
   $q=$pdo->prepare('SELECT id FROM hotels WHERE id=?');$q->execute([$data['hotel_id']]);wbAssert((bool)$q->fetch(),'Hotel not found',404);
   if($current){wbRoomValidateChange($pdo,$current,$data);if((int)$current['hotel_id']!==$data['hotel_id'])wbAssert(wbRoomActiveGuests($pdo,$id)===0,'Complete active bookings before moving a room to another hotel',409);}
   $q=$pdo->prepare('SELECT id FROM rooms WHERE hotel_id=? AND room_number=? AND id<>?');$q->execute([$data['hotel_id'],$data['room_number'],$id]);wbAssert(!$q->fetchColumn(),'This room number already exists at this hotel',409);
   $image=$newImage??(!empty($_POST['remove_image'])?null:($current['image']??null));
   $values=[$data['hotel_id'],$data['room_number'],$data['room_type'],$data['price'],$data['capacity'],$data['status'],$data['description'],$image];
   if($id){$values[]=$id;$pdo->prepare('UPDATE rooms SET hotel_id=?,room_number=?,room_type=?,price=?,capacity=?,status=?,description=?,image=? WHERE id=?')->execute($values);}
   else $pdo->prepare('INSERT INTO rooms(hotel_id,room_number,room_type,price,capacity,status,description,image) VALUES(?,?,?,?,?,?,?,?)')->execute($values);
   return (string)($current['image']??'');
  });
  if($newImage!==null||!empty($_POST['remove_image']))wbRoomPhotoCleanup($pdo,$old);
  header('Location: rooms.php?success='.($id?'updated':'created'));exit;
 }catch(Throwable $failure){if($newImage!==null)wbRoomPhotoCleanup($pdo,$newImage);$error=$failure instanceof WbDomainError?$failure->getMessage():'Could not save room. Check image permissions and room details.';if(!($failure instanceof WbDomainError))error_log((string)$failure);}
}
ob_start();
?>
<section style="padding:28px;max-width:1100px;margin:auto"><h1><?=$id?'Edit room':'Add room'?></h1><p>Add a photo and describe this specific room, including beds, facilities and view.</p><a href="rooms.php">← All rooms</a><?php if($error):?><p role="alert" style="color:#b91c1c"><?=ae($error)?></p><?php endif;?>
<form method="post" enctype="multipart/form-data" class="ar-form"><input type="hidden" name="csrf" value="<?=ae(adminCsrf())?>"><input type="hidden" name="id" value="<?=$id?>">
<label>Hotel<select name="hotel_id" required><option value="">Select hotel</option><?php foreach($hotels as $hotel):?><option value="<?=(int)$hotel['id']?>" <?=(int)$room['hotel_id']===(int)$hotel['id']?'selected':''?>><?=ae($hotel['name'])?></option><?php endforeach;?></select></label>
<?php foreach(['room_number'=>'Room number','room_type'=>'Room type','price'=>'Price / night (USD)','capacity'=>'Capacity'] as $key=>$label):?><label><?=$label?><input name="<?=$key?>" required type="<?=in_array($key,['price','capacity'])?'number':'text'?>" <?php if($key==='price'):?>min="0" step="0.01"<?php elseif($key==='capacity'):?>min="1" max="255"<?php else:?>maxlength="<?=$key==='room_number'?50:100?>"<?php endif;?> value="<?=ae($room[$key])?>"></label><?php endforeach;?>
<label>Status<select name="status"><?php foreach(['available','booked','occupied','maintenance','inactive'] as $state):?><option <?=$room['status']===$state?'selected':''?> value="<?=$state?>"><?=$state?></option><?php endforeach;?></select></label>
<label class="ar-wide">Room photo (JPG/PNG/WEBP, up to 3 MB)<input type="file" name="image" accept="image/jpeg,image/png,image/webp" id="roomPhotoInput"><img id="roomPhotoPreview" alt="Room photo preview" style="max-width:100%;width:360px;border-radius:16px;margin-top:12px;<?=$room['image']?'':'display:none'?>" src="<?=ae($room['image']?(preg_match('~^https?://~i',$room['image'])?$room['image']:'../uploads/'.wbMediaPath($room['image'],'rooms')):'')?>"></label>
<?php if($room['image']):?><label class="ar-wide"><span><input type="checkbox" name="remove_image" value="1"> Remove current photo (a new photo takes priority)</span></label><?php endif;?>
<label class="ar-wide">Room description<textarea name="description" rows="6" maxlength="10000" placeholder="Example: Deluxe double room, king bed, private bathroom, air conditioning, Wi-Fi, balcony and garden view."><?=ae($room['description']??'')?></textarea></label><button type="submit">Save room</button></form></section>
<style>.ar-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;background:var(--card,#fff);padding:24px;border:1px solid #dbe5e5;border-radius:20px;margin-top:22px}.ar-form label{display:flex;flex-direction:column;gap:8px;font-weight:600}.ar-form input,.ar-form select,.ar-form textarea{font:inherit;padding:12px;border:1px solid #cbd5e1;border-radius:10px;background:var(--card,#fff);color:var(--text,#123)}.ar-wide{grid-column:1/-1}.ar-form button{background:#096e67;color:white;padding:14px;border:0;border-radius:12px;font:inherit;font-weight:bold}@media(max-width:650px){.ar-form{grid-template-columns:1fr}}</style>
<script>document.getElementById('roomPhotoInput').addEventListener('change',function(){const photo=this.files[0],preview=document.getElementById('roomPhotoPreview');if(!photo)return;if(photo.size>3*1024*1024){alert('Choose an image under 3 MB');this.value='';return;}const reader=new FileReader();reader.onload=()=>{preview.src=reader.result;preview.style.display='block';};reader.readAsDataURL(photo);});</script>
<?php $pageContent=ob_get_clean();require dirname(__DIR__).'/includes/header-sidebar.php';
