<?php

declare(strict_types=1);

header(
    "Content-Type: application/json; charset=UTF-8"
);

require_once dirname(__DIR__)
    . "/config/database.php";

require_once dirname(__DIR__,2) . '/lib/media.php';

$search =
    trim(
        (string)(
            $_GET["search"]
            ?? ""
        )
    );

try {

    $sql = "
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

            COUNT(rm.id)
                AS room_count,

            COALESCE(
                MIN(
                    CASE
                        WHEN rm.status = 'available'
                        THEN rm.price
                    END
                ),
                0
            ) AS starting_price,

            COUNT(
                CASE
                    WHEN rm.status = 'available'
                    THEN 1
                END
            ) AS available_rooms

        FROM hotels h

        LEFT JOIN rooms rm
            ON rm.hotel_id = h.id

        WHERE h.status = 'active'
    ";

    $params = [];

    if ($search !== "") {

        $sql .= "
            AND (
                h.name LIKE ?
                OR h.city LIKE ?
                OR h.address LIKE ?
                OR h.description LIKE ?
            )
        ";

        $keyword =
            "%" . $search . "%";

        $params = [
            $keyword,
            $keyword,
            $keyword,
            $keyword
        ];
    }

    $sql .= "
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
            h.status

        ORDER BY h.id DESC
    ";

    $stmt =
        $pdo->prepare($sql);

    $stmt->execute(
        $params
    );

    $hotels =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

    foreach (
        $hotels
        as &$hotel
    ) {

        $hotel["id"] =
            (int)$hotel["id"];

        $hotel["room_count"] =
            (int)$hotel["room_count"];

        $hotel["starting_price"] =
            (float)$hotel[
                "starting_price"
            ];

        $hotel["available_rooms"] =
            (int)$hotel[
                "available_rooms"
            ];
    $hotel['image_url'] = wbMediaPath((string)(!empty($hotel['image']) ? $hotel['image'] : ($hotel['logo_url'] ?? '')), 'hotels');
    }

    unset($hotel);

    echo json_encode(
        [
            "success" => true,

            "message" =>
                "Hotels loaded successfully",

            "hotels" =>
                $hotels
        ],

        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
    );

} catch (Throwable $e) {

    http_response_code(500);

    echo json_encode([
        "success" => false,

        "message" =>
            $e->getMessage(),

        "hotels" => []
    ]);
}