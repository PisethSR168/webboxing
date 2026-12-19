<?php

declare(strict_types=1);

header("Content-Type: application/json; charset=UTF-8");

require_once dirname(__DIR__) . "/config/database.php";

require_once dirname(__DIR__,2) . '/lib/media.php';

/*
|--------------------------------------------------------------------------
| HOTEL ID
|--------------------------------------------------------------------------
*/

$hotelId = (int)($_GET["hotel_id"] ?? 0);

if ($hotelId <= 0) {

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" => "Invalid hotel ID",
        "rooms" => []
    ]);

    exit;
}

try {

    /*
    |--------------------------------------------------------------------------
    | CHECK HOTEL
    |--------------------------------------------------------------------------
    */

    $hotelStmt = $pdo->prepare("
        SELECT
            id,
            name,
            city,
            address
        FROM hotels
        WHERE id = :hotel_id
          AND status = 'active'
        LIMIT 1
    ");

    $hotelStmt->execute([
        ":hotel_id" => $hotelId
    ]);

    $hotel = $hotelStmt->fetch(PDO::FETCH_ASSOC);

    if (!$hotel) {

        http_response_code(404);

        echo json_encode([
            "success" => false,
            "message" => "Hotel not found",
            "rooms" => []
        ]);

        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | LOAD AVAILABLE ROOMS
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

        WHERE rm.hotel_id = :hotel_id
          AND rm.status = 'available'

        ORDER BY
            rm.price ASC,
            rm.room_number ASC
    ");

    $stmt->execute([
        ":hotel_id" => $hotelId
    ]);

    $rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | CONVERT TYPES
    |--------------------------------------------------------------------------
    */

    foreach ($rooms as &$room) {

        $room["id"] =
            (int)$room["id"];

        $room["hotel_id"] =
            (int)$room["hotel_id"];

        $room["price"] =
            (float)$room["price"];

        $room["capacity"] =
            (int)$room["capacity"];
    $room['image_url'] = wbMediaPath((string)($room['image'] ?? ''), 'rooms');
    }

    unset($room);

    /*
    |--------------------------------------------------------------------------
    | HOTEL TYPES
    |--------------------------------------------------------------------------
    */

    $hotel["id"] =
        (int)$hotel["id"];

    /*
    |--------------------------------------------------------------------------
    | RESPONSE
    |--------------------------------------------------------------------------
    */

    echo json_encode(
        [
            "success" => true,
            "message" => "Rooms loaded successfully",

            "hotel" => $hotel,

            "count" => count($rooms),

            "rooms" => $rooms
        ],
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
    );

} catch (Throwable $e) {

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => $e->getMessage(),
        "rooms" => []
    ]);
}