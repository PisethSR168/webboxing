<?php
declare(strict_types=1);
if (!isset($roomEditorActor, $roomEditorHotelId, $roomEditorIsManager)) { http_response_code(403); exit('Forbidden'); }
require_once dirname(__DIR__, 2) . '/lib/room_management.php';
require_once dirname(__DIR__, 2) . '/lib/media.php';
$actor = $roomEditorActor;
$hotelId = (int)$roomEditorHotelId;
$canCreate = strtolower((string)$actor['role']) === 'manager';
$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['room_editor_csrf'])) $_SESSION['room_editor_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['room_editor_csrf'];
$flash = ''; $error = ''; $edit = null; $newImage = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        wbAssert(hash_equals($csrf, (string)($_POST['csrf'] ?? '')), 'Invalid request. Reload the page.', 403);
        $id = (int)($_POST['id'] ?? 0);
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'delete') {
            wbRoomArchive($pdo, $id, $actor);
            $flash = 'Room archived and photo removed. Booking history is preserved.';
        } elseif ($action === 'remove_photo') {
            wbRoomRemovePhoto($pdo, $id, $actor);
            $flash = 'Room photo deleted.';
        } elseif ($action === 'save') {
            $old = null;
            // Authorize the record before accepting any upload; never trust old_image from POST.
            if ($id > 0) $old = wbRoomScoped($pdo, $id, $actor);
            else wbAssert($canCreate, 'Only a manager can create rooms', 403);
            $number = trim((string)($_POST['room_number'] ?? ''));
            $type = trim((string)($_POST['room_type'] ?? ''));
            $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
            $capacity = filter_var($_POST['capacity'] ?? null, FILTER_VALIDATE_INT);
            wbAssert($number !== '' && strlen($number) <= 50 && $type !== '' && strlen($type) <= 100, 'Enter a room number and room type within the field limits', 422);
            wbAssert($price !== false && is_finite((float)$price) && $price >= 0 && $capacity !== false && $capacity >= 1 && $capacity <= 255, 'Enter a valid price and capacity (1–255)', 422);
            $description = trim((string)($_POST['description'] ?? ''));
            wbAssert(strlen($description) <= 10000, 'Description is too long', 422);
            $state = (string)($_POST['status'] ?? ($old['status'] ?? 'available'));
            wbAssert(in_array($state, ['available','booked','occupied','maintenance','inactive'], true), 'Invalid room status', 422);
            $newImage = wbRoomUploadPhoto($_FILES['image'] ?? []);
            $oldPath = wbTransaction($pdo, function () use ($pdo, $actor, $hotelId, $id, $number, $type, $capacity, $price, $state, $description, $newImage) {
                $current = $id > 0 ? wbRoomScoped($pdo, $id, $actor, true) : null;
                wbAccess($actor, $hotelId);
                if ($current) wbRoomValidateChange($pdo, $current, ['capacity'=>$capacity,'status'=>$state]);
                $q = $pdo->prepare('SELECT id FROM rooms WHERE hotel_id=? AND room_number=? AND id<>?');
                $q->execute([$hotelId, $number, $id]);
                wbAssert(!$q->fetchColumn(), 'This room number already exists', 409);
                $image = $newImage ?? ($current['image'] ?? null);
                if ($id > 0) $pdo->prepare('UPDATE rooms SET room_number=?,room_type=?,capacity=?,price=?,status=?,description=?,image=? WHERE id=? AND hotel_id=?')->execute([$number,$type,$capacity,$price,$state,$description,$image,$id,$hotelId]);
                else $pdo->prepare('INSERT INTO rooms(hotel_id,room_number,room_type,capacity,price,status,description,image) VALUES(?,?,?,?,?,?,?,?)')->execute([$hotelId,$number,$type,$capacity,$price,$state,$description,$image]);
                return (string)($current['image'] ?? '');
            });
            if ($newImage !== null) wbRoomPhotoCleanup($pdo, $oldPath);
            $newImage = null;
            $flash = 'Room saved successfully.';
        } else throw new WbDomainError('Invalid action', 422);
    } catch (Throwable $failure) {
        if ($newImage !== null) wbRoomPhotoCleanup($pdo, $newImage);
        if ($failure instanceof WbDomainError) $error = $failure->getMessage();
        else { error_log('Room editor error: '.$failure->getMessage()); $error = 'Could not save changes. Check room details and upload permissions.'; }
    }
}
if ((int)($_GET['edit'] ?? 0) > 0) {
    try { $edit = wbRoomScoped($pdo, (int)$_GET['edit'], $actor); }
    catch (WbDomainError $failure) { $error = $failure->getMessage(); }
}
$search = trim((string)($_GET['search'] ?? ''));
$q = $pdo->prepare('SELECT * FROM rooms WHERE hotel_id=? AND (room_number LIKE ? OR room_type LIKE ?) ORDER BY room_number');
$q->execute([$hotelId,'%'.$search.'%','%'.$search.'%']); $rooms = $q->fetchAll();
$imageUrl = static function ($value): string {
    $value = (string)$value;
    if (preg_match('~^https?://~i', $value)) return $value;
    if ($value === '') return '';
    return '../uploads/rooms/' . rawurlencode(basename(str_replace('\\','/',$value)));
};
if ($roomEditorIsManager) managerLayoutStart('Room Management'); else staffStart('Room Management');
?>
<style>.room-tools{display:flex;gap:8px;flex-wrap:wrap}.room-tools form{display:inline}.room-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.room-form label{display:flex;flex-direction:column;gap:6px}.room-form input,.room-form textarea,.room-form select{font:inherit;padding:10px;border:1px solid #dbe2ee;border-radius:8px}.room-form .wide{grid-column:1/-1}.room-thumb{width:100px;height:70px;object-fit:cover;border-radius:10px}.room-danger{background:#b91c1c;color:white}.room-status{font-size:12px;color:#526272}@media(max-width:650px){.room-form{grid-template-columns:1fr}}</style>
<?php if ($flash): ?><div class="flash"><?=$escape($flash)?></div><?php endif; ?>
<?php if ($error): ?><div class="flash error" role="alert"><?=$escape($error)?></div><?php endif; ?>
<?php if ($edit || $canCreate): ?>
<section class="card"><h2><?=$edit?'Edit Room':'Add Room'?></h2>
<form method="post" enctype="multipart/form-data" class="room-form">
<input type="hidden" name="csrf" value="<?=$escape($csrf)?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=(int)($edit['id']??0)?>">
<label>Room number<input required maxlength="50" name="room_number" value="<?=$escape($edit['room_number']??'')?>"></label>
<label>Room type<input required maxlength="100" name="room_type" value="<?=$escape($edit['room_type']??'Standard')?>"></label>
<label>Capacity<input required type="number" min="1" max="255" name="capacity" value="<?=(int)($edit['capacity']??1)?>"></label>
<label>Price per night (USD)<input required type="number" min="0" step="0.01" name="price" value="<?=$escape($edit['price']??0)?>"></label>
<label>Status<select name="status"><?php foreach(['available','maintenance','inactive','booked','occupied'] as $state):?><option value="<?=$state?>" <?=$state===($edit['status']??'available')?'selected':''?>><?=$escape(ucfirst($state))?></option><?php endforeach;?></select></label>
<label>Replace image (JPG/PNG/WEBP, up to 3 MB)<input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
<label class="wide">Description<textarea name="description" rows="3" maxlength="10000"><?=$escape($edit['description']??'')?></textarea></label>
<div class="wide room-tools"><button class="btn" type="submit">Save room</button><?php if($edit):?><a class="btn gray" href="rooms.php">Cancel edit</a><?php endif;?></div>
</form></section>
<?php endif;?>
<section class="card"><h2>Your hotel's rooms</h2><form method="get" class="room-tools"><input name="search" value="<?=$escape($search)?>" placeholder="Room number or type"><button class="btn">Search</button></form>
<div style="overflow:auto"><table><thead><tr><th>Photo</th><th>Room</th><th>Price / night</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach($rooms as $room):?><tr><td><?php if(!empty($room['image'])):?><img class="room-thumb" src="<?=$escape($imageUrl($room['image']))?>" alt="Room <?=$escape($room['room_number'])?>" loading="lazy"><?php if(wbMediaExists((string)$room['image'],'rooms')===false):?><div style="color:#b91c1c">Photo file missing — edit and upload again</div><?php endif;?><?php else:?>No photo<?php endif;?></td><td><strong><?=$escape($room['room_number'])?></strong><br><?=$escape($room['room_type'])?> · <?=(int)$room['capacity']?> guests</td><td>$<?=number_format((float)$room['price'],2)?></td><td class="room-status"><?=$escape($room['status'])?></td><td><div class="room-tools"><a class="btn" href="rooms.php?edit=<?=(int)$room['id']?>">Edit</a>
<?php foreach(['remove_photo'=>'Delete photo','delete'=>'Delete room'] as $action=>$label):if($action==='remove_photo'&&empty($room['image']))continue;?><form method="post" onsubmit="return confirm('<?=$action==='delete'?'Delete this room? Booking history will be retained.':'Delete this photo?'?>')"><input type="hidden" name="csrf" value="<?=$escape($csrf)?>"><input type="hidden" name="action" value="<?=$action?>"><input type="hidden" name="id" value="<?=(int)$room['id']?>"><button type="submit" class="btn room-danger"><?=$label?></button></form><?php endforeach;?></div></td></tr><?php endforeach;?>
<?php if(!$rooms):?><tr><td colspan="5">No rooms found.</td></tr><?php endif;?></tbody></table></div></section>
<?php if($roomEditorIsManager)managerLayoutEnd();else staffEnd(); ?>
