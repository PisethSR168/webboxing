<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['success'=>false,'message'=>'Only GET is allowed']);
    exit;
}
echo json_encode(['success'=>true,'message'=>'We Booking API path is reachable','data'=>['health'=>'health.php']], JSON_UNESCAPED_SLASHES);
