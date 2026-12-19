<?php
require __DIR__ . '/_staff.php';
require_once dirname(__DIR__) . '/includes/report_export.php';

/* Staff get the operational reports. The financial monthly summary stays manager-only. */
$reportTypes = wbReportTypes(false);
$q = $pdo->prepare('SELECT name FROM hotels WHERE id=?');
$q->execute([$staffHotelId]);
$hotelName = (string)($q->fetchColumn() ?: 'hotel');

if (isset($_GET['download'])) wbReportDownload($pdo, $staffHotelId, $hotelName, $reportTypes);

staffStart('Reports'); ?>
<div class="card">
    <h2>Download reports</h2>
    <p style="color:#64748b">Hotel: <strong><?= se($hotelName) ?></strong></p>
    <?php wbReportForm($reportTypes); ?>
</div>
<?php staffEnd();
