<?php

declare(strict_types=1);

header("Content-Type: application/json; charset=UTF-8");

require_once dirname(__DIR__) . "/config/database.php";

require_once dirname(__DIR__,2) . '/lib/media.php';

/*
|--------------------------------------------------------------------------
| ROOM ID
|--------------------------------------------------------------------------
*/

$roomId = (int)($_GET["room_id"] ?? 0);

if ($roomId <= 0) {

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" => "Invalid room ID",
        "room" => null
    ]);

    exit;
}

try {

    /*
    |--------------------------------------------------------------------------
    | ROOM + HOTEL
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT

            rm.id,
            rm.hotel_id,
            rm.room_number,
            rm.room_type,
            rm.price,
            rm.capacity,
            rm.status,
            rm.description,
            rm.image,
            rm.created_at,
            rm.updated_at,

            h.name AS hotel_name,
            h.city AS hotel_city,
            h.address AS hotel_address

        FROM rooms rm

        INNER JOIN hotels h
            ON h.id = rm.hotel_id

        WHERE rm.id = :room_id

        LIMIT 1
    ");

    $stmt->execute([
        ":room_id" => $roomId
    ]);

    $room = $stmt->fetch(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | NOT FOUND
    |--------------------------------------------------------------------------
    */

    if (!$room) {

        http_response_code(404);

        echo json_encode([
            "success" => false,
            "message" => "Room not found",
            "room" => null
        ]);

        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | CONVERT TYPES
    |--------------------------------------------------------------------------
    */

    $room["id"] =
        (int)$room["id"];

    $room["hotel_id"] =
        (int)$room["hotel_id"];

    $room["price"] =
        (float)$room["price"];

    $room["capacity"] =
        (int)$room["capacity"];

    /*
    |--------------------------------------------------------------------------
    | RESPONSE
    |--------------------------------------------------------------------------
    */

    $room['image_url'] = wbMediaPath((string)($room['image'] ?? ''), 'rooms');

    echo json_encode(
        [
            "success" => true,
            "message" => "Room loaded successfully",
            "room" => $room
        ],
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
    );

} catch (Throwable $e) {

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => $e->getMessage(),
        "room" => null
    ]);
}
