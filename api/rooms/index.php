<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once dirname(__DIR__,2) . '/lib/room_management.php';

function normalizeRoom(array $room): array
{
    foreach (['id', 'hotel_id', 'capacity'] as $field) $room[$field] = (int)($room[$field] ?? 0);
    $room['price'] = (float)($room['price'] ?? 0);
    foreach (['room_number', 'room_type', 'status', 'description', 'image', 'hotel_name', 'hotel_city', 'hotel_address'] as $field) $room[$field] = (string)($room[$field] ?? '');
    $room['image_url'] = wbMediaPath($room['image'], 'rooms');
    $room['image_exists'] = wbMediaExists($room['image'], 'rooms');
    return $room;
}

function roomRow(PDO $pdo, int $id): ?array
{
    $query = $pdo->prepare('SELECT r.id, r.hotel_id, r.room_number, r.room_type, r.price, r.capacity, r.status, r.description, r.image, r.created_at, h.name AS hotel_name, h.city AS hotel_city, h.address AS hotel_address FROM rooms r JOIN hotels h ON h.id = r.hotel_id WHERE r.id = ? LIMIT 1');
    $query->execute([$id]);
    $room = $query->fetch();
    return $room ? normalizeRoom($room) : null;
}

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$id = idParam();

try {
    if ($method === 'GET') {
        if ($id > 0) {
            $room = roomRow($pdo, $id);
            if (!$room) fail('Room not found', 404);
            ok($room, 'Room loaded successfully');
        }
        [$page, $limit, $offset] = pagination();
        $hotelId = max(0, (int)($_GET['hotel_id'] ?? 0));
        $status = strtolower(trim((string)($_GET['status'] ?? '')));
        if ($status !== '') requireAllowedValue($status, ['available', 'booked', 'occupied', 'maintenance', 'inactive'], 'room status');
        $manage = ($_GET['manage'] ?? '') === '1';
        $where = $manage ? ['1=1'] : ["h.status = 'active'", "r.status <> 'inactive'"]; $params = [];
        if ($manage) {
            $actor = requireRole(['admin','manager','staff']);
            if (strtolower((string)$actor->role) !== 'admin') {
                $assigned = (int)($actor->hotel_id ?? 0);
                wbAssert($assigned > 0, 'Hotel assignment is required', 403);
                wbAssert($hotelId === 0 || $hotelId === $assigned, 'Forbidden', 403);
                $hotelId = $assigned;
            }
        }
        if ($hotelId > 0) { $where[] = 'r.hotel_id = ?'; $params[] = $hotelId; }
        if ($status !== '' && empty($_GET['check_in'])) { $where[] = 'r.status = ?'; $params[] = $status; }
        if (!empty($_GET['check_in'])) $where[]="r.status NOT IN ('maintenance','inactive')";
        $checkIn = (string)($_GET['check_in'] ?? ''); $checkOut = (string)($_GET['check_out'] ?? '');
        if ($checkIn !== '' || $checkOut !== '') {
            $in=wbDate($checkIn);$out=wbDate($checkOut);wbAssert($out>$in,'Check-out must follow check-in',422);
            $where[]="NOT EXISTS (SELECT 1 FROM reservations x WHERE x.room_id=r.id AND x.status IN ('pending','confirmed','checked_in') AND x.check_in<? AND x.check_out>?)";
            $params[]=$checkOut;$params[]=$checkIn;
        }
        if ((int)($_GET['guests']??0)>0) {$where[]='r.capacity>=?';$params[]=(int)$_GET['guests'];}
        $whereSql = implode(' AND ', $where);
        $statement = $pdo->prepare("SELECT r.id, r.hotel_id, r.room_number, r.room_type, r.price, r.capacity, r.status, r.description, r.image, r.created_at, h.name AS hotel_name, h.city AS hotel_city, h.address AS hotel_address FROM rooms r JOIN hotels h ON h.id = r.hotel_id WHERE {$whereSql} ORDER BY r.id DESC LIMIT {$limit} OFFSET {$offset}");
        $statement->execute($params);
        $rooms = array_map('normalizeRoom', $statement->fetchAll());
        $count = $pdo->prepare("SELECT COUNT(*) FROM rooms r JOIN hotels h ON h.id = r.hotel_id WHERE {$whereSql}");
        $count->execute($params);
        $total = (int)$count->fetchColumn();
        ok(['items' => $rooms, 'rooms' => $rooms, 'pagination' => ['page' => $page, 'limit' => $limit, 'total' => $total, 'total_pages' => $total ? (int)ceil($total / $limit) : 0]], 'Rooms loaded successfully');
    }

    $user = requireRole(['admin', 'manager', 'staff']);
    $data = body();
    if ($method === 'POST') {
        wbAssert(strtolower((string)$user->role) !== 'staff', 'Only admin or manager can create rooms', 403);
        foreach (['hotel_id', 'room_number', 'room_type', 'price', 'capacity'] as $field) if (!isset($data[$field]) || trim((string)$data[$field]) === '') fail("{$field} is required", 422);
        $hotelId = max(0, (int)$data['hotel_id']);
        requireHotelAccess($pdo, $user, $hotelId);
        wbAssert(is_numeric($data['price']) && filter_var($data['capacity'], FILTER_VALIDATE_INT) !== false, 'Enter a numeric price and a whole-number capacity', 422);
        $price = (float)$data['price']; $capacity = (int)$data['capacity'];
        if (!is_finite($price) || $price < 0 || $capacity < 1 || $capacity > 255) fail('Price and capacity must be valid', 422);
        $status = requireAllowedValue(strtolower((string)($data['status'] ?? 'available')), ['available', 'booked', 'occupied', 'maintenance', 'inactive'], 'room status');
        $duplicate = $pdo->prepare('SELECT id FROM rooms WHERE hotel_id=? AND room_number=? LIMIT 1');
        $duplicate->execute([$hotelId, trim((string)$data['room_number'])]);
        wbAssert(!$duplicate->fetchColumn(), 'This room number already exists', 409);
        $insert = $pdo->prepare('INSERT INTO rooms (hotel_id, room_number, room_type, price, capacity, status, description, image) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $insert->execute([$hotelId, stringOrNull($data['room_number'], 50), stringOrNull($data['room_type'], 100), $price, $capacity, $status, stringOrNull($data['description'] ?? null, 10000), stringOrNull($data['image'] ?? ($data['image_url'] ?? null), 255)]);
        ok(roomRow($pdo, (int)$pdo->lastInsertId()), 'Room created', 201);
    }

    if ($id < 1) fail('id is required', 422);
    if ($method === 'DELETE') {
        if (($_GET['image_only'] ?? '') === '1') { wbRoomRemovePhoto($pdo, $id, (array)$user); ok(null, 'Room photo deleted'); }
        wbRoomArchive($pdo, $id, (array)$user); ok(null, 'Room archived and photo removed');
    }
    $pdo->beginTransaction();
    $room = wbRoomScoped($pdo, $id, (array)$user, true);
    if (!$room) fail('Room not found', 404);
    requireHotelAccess($pdo, $user, (int)$room['hotel_id']);
    if (in_array($method, ['PUT', 'PATCH'], true)) {
        foreach (['room_number','room_type'] as $required) if (array_key_exists($required,$data)) wbAssert(trim((string)$data[$required]) !== '', $required . ' is required', 422);
        if (array_key_exists('capacity',$data)) wbAssert(filter_var($data['capacity'],FILTER_VALIDATE_INT) !== false, 'Capacity must be a whole number', 422);
        if (array_key_exists('room_number',$data)) {
            $duplicate=$pdo->prepare('SELECT id FROM rooms WHERE hotel_id=? AND room_number=? AND id<>? LIMIT 1');
            $duplicate->execute([(int)$room['hotel_id'],trim((string)$data['room_number']),$id]);
            wbAssert(!$duplicate->fetchColumn(),'This room number already exists',409);
        }
        wbRoomValidateChange($pdo, $room, $data);
        if (array_key_exists('image_url', $data) && !array_key_exists('image', $data)) $data['image'] = $data['image_url'];
        unset($data['image_url']);
        if (!empty($data['remove_image'])) { $data['image'] = null; unset($data['image_url']); }
        $allowed = ['room_number' => 50, 'room_type' => 100, 'description' => 10000, 'image' => 255]; $fields = []; $params = [];
        foreach ($allowed as $field => $length) if (array_key_exists($field, $data)) { $fields[] = "{$field} = ?"; $params[] = stringOrNull($data[$field], $length); }
        if (array_key_exists('price', $data)) { if (!is_numeric($data['price']) || !is_finite((float)$data['price']) || (float)$data['price'] < 0) fail('price must be zero or greater', 422); $fields[] = 'price = ?'; $params[] = (float)$data['price']; }
        if (array_key_exists('capacity', $data)) { if ((int)$data['capacity'] < 1 || (int)$data['capacity'] > 255) fail('capacity must be at least 1', 422); $fields[] = 'capacity = ?'; $params[] = (int)$data['capacity']; }
        if (array_key_exists('status', $data)) { $fields[] = 'status = ?'; $params[] = requireAllowedValue(strtolower((string)$data['status']), ['available', 'booked', 'occupied', 'maintenance', 'inactive'], 'room status'); }
        if ($fields === []) fail('No fields to update', 422);
        $params[] = $id;
        $pdo->prepare('UPDATE rooms SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($params);
        $pdo->commit();
        if (array_key_exists('image', $data) || array_key_exists('image_url', $data)) wbRoomPhotoCleanup($pdo, (string)($room['image'] ?? ''));
        ok(roomRow($pdo, $id), 'Room updated');
    }

    if ($pdo->inTransaction()) $pdo->rollBack();
    fail('Method not allowed', 405);
} catch (Throwable $exception) { if ($pdo->inTransaction()) $pdo->rollBack(); dbError($exception); }
