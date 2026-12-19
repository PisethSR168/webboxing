<?php
declare(strict_types=1);
// The booking form already validates date overlap and calculates totals on the
// server. Administrators can safely use the same reliable creation flow.
require_once __DIR__ . '/_admin.php';
header('Location: ../user/booking.php');
exit;
