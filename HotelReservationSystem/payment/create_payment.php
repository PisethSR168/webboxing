<?php
if(session_status()===PHP_SESSION_NONE)session_start();
$id=(int)($_GET['reservation_id']??$_POST['reservation_id']??0);
header('Location: ../user/bank_payment.php?reservation_id='.$id);exit;
