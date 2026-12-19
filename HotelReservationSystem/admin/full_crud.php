<?php
require __DIR__.'/_admin.php';
$routes=['hotel'=>'hotels.php','room'=>'rooms.php','reservation'=>'reservations.php','payment'=>'payments.php','user'=>'users.php'];
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);exit('Use the validated management forms to save changes.');}
$module=(string)($_GET['module']??'hotel');header('Location: '.($routes[$module]??'hotels.php'));exit;
