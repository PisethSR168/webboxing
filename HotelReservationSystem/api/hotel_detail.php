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
        "hotel" => null
    ]);

    exit;
}

try {

    /*
    |--------------------------------------------------------------------------
    | HOTEL + ROOM SUMMARY
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT

            h.id,
            h.name,
            h.address,
            h.city,
            h.phone,
            h.email,
            h.image,
            h.logo_url,
            h.description,
            h.status,
            h.created_at,

            COUNT(rm.id)
                AS room_count,

            COUNT(
                CASE
                    WHEN rm.status = 'available'
                    THEN 1
                END
            ) AS available_rooms,

            COALESCE(
                MIN(
                    CASE
                        WHEN rm.status = 'available'
                        THEN rm.price
                    END
                ),
                0
            ) AS starting_price

        FROM hotels h

        LEFT JOIN rooms rm
            ON rm.hotel_id = h.id

        WHERE h.id = :hotel_id
          AND h.status = 'active'

        GROUP BY

            h.id,
            h.name,
            h.address,
            h.city,
            h.phone,
            h.email,
            h.image,
            h.logo_url,
            h.description,
            h.status,
            h.created_at

        LIMIT 1
    ");

    $stmt->execute([
        ":hotel_id" => $hotelId
    ]);

    $hotel = $stmt->fetch(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | NOT FOUND
    |--------------------------------------------------------------------------
    */

    if (!$hotel) {

        http_response_code(404);

        echo json_encode([
            "success" => false,
            "message" => "Hotel not found",
            "hotel" => null
        ]);

        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | CONVERT DATA TYPES
    |--------------------------------------------------------------------------
    */

    $hotel["id"] =
        (int)$hotel["id"];

    $hotel["room_count"] =
        (int)$hotel["room_count"];

    $hotel["available_rooms"] =
        (int)$hotel["available_rooms"];

    $hotel["starting_price"] =
        (float)$hotel["starting_price"];

    /*
    |--------------------------------------------------------------------------
    | RESPONSE
    |--------------------------------------------------------------------------
    */

    $hotel['image_url'] = wbMediaPath((string)(!empty($hotel['image']) ? $hotel['image'] : ($hotel['logo_url'] ?? '')), 'hotels');

    echo json_encode(
        [
            "success" => true,
            "message" => "Hotel loaded successfully",
            "hotel" => $hotel
        ],
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
    );

} catch (Throwable $e) {

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => $e->getMessage(),
        "hotel" => null
    ]);
}