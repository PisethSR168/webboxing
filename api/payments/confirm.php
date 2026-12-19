<?php
require_once dirname(__DIR__).'/config/bootstrap.php';if($_SERVER['REQUEST_METHOD']!=='POST')fail('Only POST is allowed',405);$u=(array)authUser();$d=body();try{ok(wbConfirmPayment($pdo,(int)($d['payment_id']??0),$u,($d['status']??'paid')==='success'?'paid':(string)($d['status']??'paid')),'Payment confirmed');}catch(Throwable $e){dbError($e);}
