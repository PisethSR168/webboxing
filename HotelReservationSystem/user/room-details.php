<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . "/config/database.php";

if (!isset($_SESSION["user"])) {
    header("Location: ../auth/login.php");
    exit;
}

function detailEscape(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function storedImageUrl(?string $image, string $folder): string
{
    $image = trim((string)$image);
    if ($image === "") {
        return "";
    }
    if (preg_match('~^https?://~i', $image)) {
        return $image;
    }
    return "../uploads/" . $folder . "/" . rawurlencode(basename($image));
}

$roomId = (int)($_GET["id"] ?? 0);

if ($roomId <= 0) {
    http_response_code(400);
    exit("Invalid room ID.");
}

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
        rm.image AS room_image,
        h.name AS hotel_name,
        h.city AS hotel_city,
        h.address AS hotel_address,
        h.phone AS hotel_phone,
        h.email AS hotel_email,
        h.rating AS hotel_rating,
        h.image AS hotel_image
    FROM rooms rm
    INNER JOIN hotels h ON h.id = rm.hotel_id
    WHERE rm.id = ? AND h.status = 'active'
    LIMIT 1
");
$stmt->execute([$roomId]);
$room = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$room) {
    http_response_code(404);
    exit("Room not found.");
}

$image = storedImageUrl($room["room_image"] ?? null, "rooms");
if ($image === "") {
    $image = storedImageUrl($room["hotel_image"] ?? null, "hotels");
}
if ($image === "") {
    $image = "https://images.unsplash.com/photo-1611892440504-42a792e24d32?auto=format&fit=crop&w=1600&q=85";
}

$status = strtolower((string)($room["status"] ?? "available"));
$canBook = $status === "available";
$location = trim((string)($room["hotel_address"] ?: $room["hotel_city"] ?: ""));
$mapUrl = $location !== ""
    ? "https://www.google.com/maps/search/?api=1&query=" . rawurlencode($location)
    : "";

$query = http_build_query([
    "hotel_id" => (int)$room["hotel_id"],
    "room_id" => (int)$room["id"],
    "check_in" => (string)($_GET["check_in"] ?? ""),
    "check_out" => (string)($_GET["check_out"] ?? ""),
    "adults" => max(1, (int)($_GET["adults"] ?? 1)),
    "children" => max(0, (int)($_GET["children"] ?? 0)),
]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= detailEscape($room["room_type"]) ?> Room - We Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        :root{--primary:#2563eb;--dark:#0f172a;--muted:#64748b;--line:#e2e8f0;--green:#16a34a}
        *{box-sizing:border-box} body{margin:0;font-family:"Plus Jakarta Sans",sans-serif;color:var(--dark);background:#f5f7fb}
        a{text-decoration:none;color:inherit}.container{width:min(1180px,calc(100% - 32px));margin:auto}
        .detail-page{padding:34px 0 70px}.breadcrumb{display:flex;align-items:center;gap:8px;margin-bottom:20px;color:var(--muted);font-size:12px}.breadcrumb a:hover{color:var(--primary)}
        .detail-layout{display:grid;grid-template-columns:minmax(0,1.45fr) minmax(310px,.7fr);gap:26px;align-items:start}
        .gallery,.info-card{overflow:hidden;border:1px solid var(--line);border-radius:24px;background:var(--surface);box-shadow:0 20px 55px rgba(15,23,42,.09)}
        .hero-image{position:relative;height:510px;cursor:zoom-in;overflow:hidden}.hero-image img{width:100%;height:100%;display:block;object-fit:cover;transition:.5s}.hero-image:hover img{transform:scale(1.025)}
        .hero-image::after{content:"";position:absolute;inset:55% 0 0;background:linear-gradient(transparent,rgba(15,23,42,.62));pointer-events:none}
        .image-hint{position:absolute;right:18px;bottom:18px;z-index:2;padding:9px 12px;border-radius:10px;color:#fff;background:rgba(15,23,42,.68);font-size:11px;font-weight:700;backdrop-filter:blur(8px)}
        .gallery-caption{padding:18px 22px;color:var(--muted);font-size:12px}.info-card{position:sticky;top:92px;padding:24px}
        .hotel-label{color:var(--primary);font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.08em}.title-row{display:flex;justify-content:space-between;gap:14px;margin-top:7px}.title-row h1{margin:0;font-size:27px;line-height:1.2}.status{height:max-content;padding:7px 10px;border-radius:999px;color:#166534;background:#dcfce7;font-size:9px;font-weight:800;text-transform:uppercase}.status:not(.available){color:#991b1b;background:#fee2e2}
        .location{display:flex;align-items:flex-start;gap:8px;margin-top:12px;color:var(--muted);font-size:12px}.location i{margin-top:2px;color:var(--primary)}
        .rating{display:inline-flex;align-items:center;gap:5px;margin-top:12px;color:#92400e;font-size:11px;font-weight:800}.rating i{color:#f59e0b}
        .description{margin:20px 0;color:var(--ink-2);font-size:13px;line-height:1.75}.features{display:grid;grid-template-columns:1fr 1fr;gap:10px}.feature{padding:13px;border:1px solid #eef2f7;border-radius:13px;background:var(--surface-2);font-size:11px;font-weight:700}.feature i{margin-right:7px;color:var(--primary)}
        .price-box{display:flex;justify-content:space-between;align-items:end;margin-top:20px;padding:17px;border-radius:16px;background:linear-gradient(135deg,#eff6ff,#f0fdfa)}.price-box small{display:block;color:var(--muted);font-size:10px}.price{color:var(--primary);font-size:28px;font-weight:800}
        .actions{display:grid;gap:10px;margin-top:16px}.btn{min-height:49px;display:flex;align-items:center;justify-content:center;gap:8px;border-radius:13px;font-size:12px;font-weight:800}.btn-book{color:#fff;background:linear-gradient(135deg,#2563eb,#1d4ed8);box-shadow:0 12px 25px rgba(37,99,235,.25)}.btn-map{color:#0369a1;background:#e0f2fe}.btn-disabled{color:#991b1b;background:#fee2e2}
        dialog{width:min(1050px,94vw);padding:0;border:0;border-radius:20px;background:#0f172a;box-shadow:0 30px 90px rgba(0,0,0,.45)}dialog::backdrop{background:rgba(2,6,23,.82)}dialog img{width:100%;max-height:86vh;display:block;object-fit:contain}.close{position:absolute;top:12px;right:12px;width:40px;height:40px;border:0;border-radius:50%;color:#fff;background:rgba(15,23,42,.72);cursor:pointer}
        @media(max-width:900px){.detail-layout{grid-template-columns:1fr}.info-card{position:static}.hero-image{height:420px}}
        @media(max-width:600px){.detail-page{padding-top:20px}.hero-image{height:300px}.info-card{padding:19px}.title-row{flex-direction:column}.features{grid-template-columns:1fr}.title-row h1{font-size:23px}}
    </style>
    <link rel="stylesheet" href="../assets/css/user-modern.css">
    <script src="../assets/js/user-modern.js" defer></script>
</head>
<body>
    <?php require_once dirname(__DIR__) . "/includes/user-header.php"; ?>

    <main class="detail-page">
        <div class="container">
            <div class="breadcrumb">
                <a href="dashboard.php">Home</a><i class="fa-solid fa-chevron-right"></i>
                <a href="rooms.php?hotel_id=<?= (int)$room["hotel_id"] ?>">Rooms</a><i class="fa-solid fa-chevron-right"></i>
                <span>Room <?= detailEscape($room["room_number"]) ?></span>
            </div>

            <div class="detail-layout">
                <section class="gallery">
                    <div class="hero-image" id="openImage" role="button" tabindex="0">
                        <img src="<?= detailEscape($image) ?>" alt="<?= detailEscape($room["room_type"]) ?> room">
                        <span class="image-hint"><i class="fa-solid fa-expand"></i> View full image</span>
                    </div>
                    <div class="gallery-caption">Room <?= detailEscape($room["room_number"]) ?> · <?= detailEscape($room["hotel_name"]) ?></div>
                </section>

                <aside class="info-card">
                    <div class="hotel-label"><?= detailEscape($room["hotel_name"]) ?></div>
                    <div class="title-row">
                        <h1><?= detailEscape($room["room_type"]) ?> Room</h1>
                        <span class="status <?= detailEscape($status) ?>"><?= detailEscape(ucfirst($status)) ?></span>
                    </div>
                    <div class="location"><i class="fa-solid fa-location-dot"></i><span><?= detailEscape($location ?: "Location unavailable") ?></span></div>
                    <div class="rating"><i class="fa-solid fa-star"></i><?= number_format((float)($room["hotel_rating"] ?? 0), 1) ?> hotel rating</div>
                    <p class="description"><?= detailEscape($room["description"] ?: "A comfortable room with modern facilities for a relaxing stay.") ?></p>

                    <div class="features">
                        <div class="feature"><i class="fa-solid fa-door-closed"></i>Room <?= detailEscape($room["room_number"]) ?></div>
                        <div class="feature"><i class="fa-solid fa-users"></i>Up to <?= (int)$room["capacity"] ?> guests</div>
                        <div class="feature"><i class="fa-solid fa-wifi"></i>Free Wi-Fi</div>
                        <div class="feature"><i class="fa-solid fa-shield-halved"></i>Secure booking</div>
                    </div>

                    <div class="price-box"><div><small>Price per night</small><div class="price">$<?= number_format((float)$room["price"], 2) ?></div></div><small>Taxes may apply</small></div>

                    <div class="actions">
                        <?php if ($canBook): ?>
                        <a class="btn btn-book" href="booking.php?<?= detailEscape($query) ?>"><i class="fa-solid fa-calendar-check"></i>Book This Room</a>
                        <?php else: ?>
                        <span class="btn btn-disabled"><i class="fa-solid fa-ban"></i>Room unavailable</span>
                        <?php endif; ?>
                        <?php if ($mapUrl !== ""): ?><a class="btn btn-map" href="<?= detailEscape($mapUrl) ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-map-location-dot"></i>Open Hotel Map</a><?php endif; ?>
                    </div>
                </aside>
            </div>
        </div>
    </main>

    <dialog id="imageDialog">
        <button class="close" id="closeImage" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
        <img src="<?= detailEscape($image) ?>" alt="Full room image">
    </dialog>

    <script>
        const imageDialog = document.getElementById('imageDialog');
        const openImage = document.getElementById('openImage');
        const showImage = () => imageDialog?.showModal();
        openImage?.addEventListener('click', showImage);
        openImage?.addEventListener('keydown', event => { if (event.key === 'Enter' || event.key === ' ') showImage(); });
        document.getElementById('closeImage')?.addEventListener('click', () => imageDialog?.close());
        imageDialog?.addEventListener('click', event => { if (event.target === imageDialog) imageDialog.close(); });
    </script>
</body>
</html>
