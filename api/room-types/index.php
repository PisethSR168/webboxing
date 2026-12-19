<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$id = idParam();

try {
    if ($method === 'GET') {
        $where = []; $params = [];
        if ($id > 0) { $where[] = 'rt.id = ?'; $params[] = $id; }
        $hotelId = max(0, (int)($_GET['hotel_id'] ?? 0));
        if ($hotelId > 0) { $where[] = 'rt.hotel_id = ?'; $params[] = $hotelId; }
        $sql = 'SELECT rt.*, h.name AS hotel_name, COUNT(r.id) AS room_count FROM room_types rt JOIN hotels h ON h.id = rt.hotel_id LEFT JOIN rooms r ON r.hotel_id = rt.hotel_id AND r.room_type = rt.name';
        if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= ' GROUP BY rt.id ORDER BY rt.name';
        $query = $pdo->prepare($sql); $query->execute($params); $rows = $query->fetchAll();
        foreach ($rows as &$row) { $row['id'] = (int)$row['id']; $row['hotel_id'] = (int)$row['hotel_id']; $row['capacity'] = (int)$row['capacity']; $row['base_price'] = (float)$row['base_price']; $row['room_count'] = (int)$row['room_count']; }
        unset($row);
        if ($id > 0 && $rows === []) fail('Room type not found', 404);
        ok($id > 0 ? $rows[0] : $rows, 'Room types loaded successfully');
    }
    $user = requireRole(['admin', 'manager', 'staff']); $data = body();
    if ($method === 'POST') {
        foreach (['hotel_id', 'name', 'base_price', 'capacity'] as $field) if (!isset($data[$field]) || trim((string)$data[$field]) === '') fail("{$field} is required", 422);
        $hotelId = max(0, (int)$data['hotel_id']); requireHotelAccess($pdo, $user, $hotelId);
        if ((float)$data['base_price'] < 0 || (int)$data['capacity'] < 1) fail('base_price and capacity must be valid', 422);
        $insert = $pdo->prepare('INSERT INTO room_types (hotel_id, name, description, base_price, capacity) VALUES (?, ?, ?, ?, ?)');
        $insert->execute([$hotelId, stringOrNull($data['name'], 100), stringOrNull($data['description'] ?? null, 10000), (float)$data['base_price'], (int)$data['capacity']]);
        ok(['id' => (int)$pdo->lastInsertId()], 'Room type created', 201);
    }
    if ($id < 1) fail('id is required', 422);
    $existing = $pdo->prepare('SELECT hotel_id FROM room_types WHERE id = ?'); $existing->execute([$id]); $hotelId = (int)$existing->fetchColumn();
    if (!$hotelId) fail('Room type not found', 404); requireHotelAccess($pdo, $user, $hotelId);
    if (in_array($method, ['PUT', 'PATCH'], true)) {
        $fields = []; $params = [];
        foreach (['name', 'description', 'base_price', 'capacity'] as $field) if (array_key_exists($field, $data)) { $fields[] = "{$field} = ?"; $params[] = $data[$field]; }
        if (!$fields) fail('No fields to update', 422); $params[] = $id;
        $pdo->prepare('UPDATE room_types SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($params); ok(null, 'Room type updated');
    }
    if ($method === 'DELETE') { $pdo->prepare('DELETE FROM room_types WHERE id = ?')->execute([$id]); ok(null, 'Room type deleted'); }
    fail('Method not allowed', 405);
} catch (Throwable $exception) { dbError($exception); }
