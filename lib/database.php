<?php
if (!isset($pdo) || !$pdo instanceof PDO) {
 $config = require dirname(__DIR__) . '/config/app.php';
 date_default_timezone_set('Asia/Phnom_Penh');
 try { $pdo = new PDO('mysql:host='.$config['host'].';port='.$config['port'].';dbname='.$config['database'].';charset=utf8mb4', $config['username'], $config['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>5]);
 $pdo->exec("SET time_zone = '+07:00'");
 } catch(PDOException $error) {
  error_log('We Booking database connection failed: ' . $error->getMessage());
  if(PHP_SAPI==='cli') throw new RuntimeException('Database connection failed. Check we-booking/config/app.php and create the configured database first.');
  http_response_code(500);header('Content-Type: application/json');echo json_encode(['success'=>false,'message'=>'Database connection failed. Check server database configuration.']);exit;
 }
}
require_once __DIR__ . '/booking.php';
