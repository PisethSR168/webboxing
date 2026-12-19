<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    fail('Only GET method is allowed', 405);
}

function normalizeHotel(array $hotel): array
{
    $hotel['id'] = (int)($hotel['id'] ?? 0);

    $hotel['owner_id'] = isset($hotel['owner_id'])
        ? (int)$hotel['owner_id']
        : 0;

    $hotel['name'] = (string)($hotel['name'] ?? '');
    $hotel['address'] = (string)($hotel['address'] ?? '');
    $hotel['city'] = (string)($hotel['city'] ?? '');
    $hotel['phone'] = (string)($hotel['phone'] ?? '');
    $hotel['email'] = (string)($hotel['email'] ?? '');
    $hotel['description'] = (string)($hotel['description'] ?? '');
    $hotel['status'] = strtolower((string)($hotel['status'] ?? 'active'));

    $hotel['rating'] = (float)($hotel['rating'] ?? 0);
    $hotel['review_count'] = (int)($hotel['review_count'] ?? 0);
    $hotel['room_count'] = (int)($hotel['room_count'] ?? 0);
    $hotel['available_rooms'] = (int)($hotel['available_rooms'] ?? 0);

    $hotel['starting_price'] = isset($hotel['starting_price'])
        ? (float)$hotel['starting_price']
        : 0.0;

    $photo = !empty($hotel['image']) ? (string)$hotel['image'] : (string)($hotel['logo_url'] ?? '');
    $hotel['image_url'] = wbMediaPath($photo, 'hotels');
    $hotel['image_exists'] = wbMediaExists($photo, 'hotels');

    return $hotel;
}

try {
    $hotelId = max(0, (int)($_GET['id'] ?? 0));

    if ($hotelId > 0) {
        $statement = $pdo->prepare(
            "SELECT
                h.*,
                COALESCE((SELECT AVG(v.rating) FROM reviews v JOIN reservations x ON x.id=v.reservation_id JOIN rooms rx ON rx.id=x.room_id WHERE rx.hotel_id=h.id),0) AS rating,
                (SELECT COUNT(*) FROM reviews v JOIN reservations x ON x.id=v.reservation_id JOIN rooms rx ON rx.id=x.room_id WHERE rx.hotel_id=h.id) AS review_count,
                COUNT(DISTINCT r.id) AS room_count,
                SUM(CASE WHEN LOWER(r.status) = 'available' THEN 1 ELSE 0 END) AS available_rooms,
                MIN(
                    CASE
                        WHEN LOWER(r.status) = 'available'
                        THEN r.price
                    END
                ) AS starting_price
             FROM hotels h
             LEFT JOIN rooms r ON r.hotel_id = h.id
             WHERE h.id = ?
               AND LOWER(h.status) = 'active'
             GROUP BY h.id
             LIMIT 1"
        );

        $statement->execute([$hotelId]);

        $hotel = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$hotel) {
            fail('Hotel not found', 404);
        }

        ok(
            normalizeHotel($hotel),
            'Hotel loaded successfully'
        );
    }

    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = min(100, max(1, (int)($_GET['limit'] ?? 20)));
    $offset = ($page - 1) * $limit;

    $search = trim((string)($_GET['search'] ?? ''));
    $city = trim((string)($_GET['city'] ?? ''));

    $where = [
        "LOWER(h.status) = 'active'"
    ];

    $params = [];

    if ($search !== '') {
        $where[] = "(
            h.name LIKE ?
            OR h.address LIKE ?
            OR h.description LIKE ?
            OR h.city LIKE ?
        )";

        $keyword = '%' . $search . '%';

        $params[] = $keyword;
        $params[] = $keyword;
        $params[] = $keyword;
        $params[] = $keyword;
    }

    if ($city !== '') {
        $where[] = 'h.city = ?';
        $params[] = $city;
    }

    $whereSql = implode(' AND ', $where);

    $statement = $pdo->prepare(
        "SELECT
            h.*,
                COALESCE((SELECT AVG(v.rating) FROM reviews v JOIN reservations x ON x.id=v.reservation_id JOIN rooms rx ON rx.id=x.room_id WHERE rx.hotel_id=h.id),0) AS rating,
                (SELECT COUNT(*) FROM reviews v JOIN reservations x ON x.id=v.reservation_id JOIN rooms rx ON rx.id=x.room_id WHERE rx.hotel_id=h.id) AS review_count,
            COUNT(DISTINCT r.id) AS room_count,
            SUM(CASE WHEN LOWER(r.status) = 'available' THEN 1 ELSE 0 END) AS available_rooms,
            MIN(
                CASE
                    WHEN LOWER(r.status) = 'available'
                    THEN r.price
                END
            ) AS starting_price
         FROM hotels h
         LEFT JOIN rooms r ON r.hotel_id = h.id
         WHERE {$whereSql}
         GROUP BY h.id
         ORDER BY h.id DESC
         LIMIT {$limit} OFFSET {$offset}"
    );

    $statement->execute($params);

    $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

    $hotels = [];

    foreach ($rows as $row) {
        $hotels[] = normalizeHotel($row);
    }

    $countStatement = $pdo->prepare(
        "SELECT COUNT(*)
         FROM hotels h
         WHERE {$whereSql}"
    );

    $countStatement->execute($params);

    $total = (int)$countStatement->fetchColumn();

    ok([
        'items' => $hotels,
        'hotels' => $hotels,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'total_pages' => $total > 0
                ? (int)ceil($total / $limit)
                : 0
        ]
    ], 'Hotels loaded successfully');

} catch (Throwable $exception) {
    dbError($exception);
}
