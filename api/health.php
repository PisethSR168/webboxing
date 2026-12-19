<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') fail('Only GET method is allowed', 405);
try {
    $pdo->query('SELECT 1');
    // Read no records: validate the schema required by the mobile workflows.
    foreach ([
        'SELECT id,name,email,password,phone,role,hotel_id,status,avatar_url,created_at FROM users LIMIT 0',
        'SELECT id,name,address,city,phone,email,image,logo_url,description,status FROM hotels LIMIT 0',
        'SELECT id,hotel_id,room_number,room_type,price,capacity,status,description,image FROM rooms LIMIT 0',
        'SELECT id,user_id,room_id,check_in,check_out,adults,children,notes,status,payment_status,total_amount,payment_method,transaction_id FROM reservations LIMIT 0',
        'SELECT id,reservation_id,transaction_id,amount,currency,provider,status,account_number,created_at,paid_at FROM payments LIMIT 0',
        'SELECT user_id,hotel_id FROM favorites LIMIT 0',
        'SELECT user_id,read_at FROM notifications LIMIT 0',
        'SELECT token_hash,expires_at FROM api_sessions LIMIT 0',
        'SELECT key_hash,attempts FROM login_limits LIMIT 0',
        'SELECT user_id,request_key,reservation_id FROM booking_requests LIMIT 0',
        'SELECT reservation_id,rating FROM reviews LIMIT 0',
        'SELECT id,hotel_id,name,description,base_price,capacity FROM room_types LIMIT 0'
    ] as $check) $pdo->query($check);
    ok(['service'=>'We Booking API','database'=>'connected','schema'=>'ready','time'=>gmdate(DATE_ATOM)], 'API is ready');
} catch (PDOException $exception) {
    error_log('We Booking schema check failed: '.$exception->getMessage());
    fail('Database schema is incomplete. Back up first. upgrade-existing.sql adds missing auxiliary tables only; compare older core columns with fresh-install.sql without importing it over your existing database.', 503);
} catch (Throwable $exception) { dbError($exception); }
