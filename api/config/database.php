<?php
$sharedDatabase = dirname(__DIR__, 2) . '/lib/database.php';
if (!is_file($sharedDatabase)) {
    http_response_code(503);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['success'=>false,'message'=>'Incomplete installation. Copy the complete we-booking folder, including lib and config, into htdocs.']);
    exit;
}
require_once $sharedDatabase;
