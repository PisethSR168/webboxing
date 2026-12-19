<?php
declare(strict_types=1);

/**
 * Hotel report downloads (CSV, opens in Excel) for manager and staff.
 * The hotel is ALWAYS taken from the logged-in account, never from the request,
 * so a manager/staff member can only download their own hotel's data.
 */

function wbReportTypes(bool $includeFinancialSummary): array
{
    $types = [
        'reservations' => 'Reservations (guest, room, stay, status, amount)',
        'payments'     => 'Payments (transaction, provider, amount, status)',
        'rooms'        => 'Room inventory (type, capacity, price, status)',
    ];
    if ($includeFinancialSummary) {
        $types['monthly'] = 'Monthly summary (bookings, nights, revenue)';
    }
    return $types;
}

function wbReportCell(mixed $v): string
{
    $s = (string)($v ?? '');
    // Stop spreadsheet formula injection from guest-entered text.
    if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($s)) {
        $s = "'" . $s;
    }
    return $s;
}

function wbReportDate(string $v): ?string
{
    $v = trim($v);
    if ($v === '') return null;
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
    if ($d === false || $d->format('Y-m-d') !== $v) throw new RuntimeException('Use valid dates (YYYY-MM-DD).');
    return $v;
}

/** Streams the CSV and exits. Call before any HTML output. */
function wbReportDownload(PDO $pdo, int $hotelId, string $hotelName, array $allowedTypes): void
{
    $type = (string)($_GET['download'] ?? '');
    if (!array_key_exists($type, $allowedTypes)) {
        http_response_code(403);
        exit('This report is not available for your account.');
    }
    try {
        $from = wbReportDate((string)($_GET['from'] ?? ''));
        $to = wbReportDate((string)($_GET['to'] ?? ''));
        if ($from !== null && $to !== null && $from > $to) throw new RuntimeException('"From" date must be before "To" date.');
    } catch (Throwable $e) {
        http_response_code(422);
        exit($e->getMessage());
    }

    $params = [$hotelId];
    $range = static function (string $col) use ($from, $to, &$params): string {
        $sql = '';
        if ($from !== null) { $sql .= " AND $col >= ?"; $params[] = $from . ' 00:00:00'; }
        if ($to !== null)   { $sql .= " AND $col < DATE_ADD(?, INTERVAL 1 DAY)"; $params[] = $to . ' 00:00:00'; }
        return $sql;
    };

    switch ($type) {
        case 'reservations':
            $head = ['Booking ID', 'Guest', 'Email', 'Phone', 'Room', 'Room type', 'Check-in', 'Check-out', 'Adults', 'Children', 'Status', 'Payment status', 'Payment method', 'Total (USD)', 'Created at'];
            $sql = 'SELECT r.id, u.name, u.email, u.phone, rm.room_number, rm.room_type, r.check_in, r.check_out, r.adults, r.children, r.status, r.payment_status, r.payment_method, r.total_amount, r.created_at
                    FROM reservations r JOIN rooms rm ON rm.id=r.room_id LEFT JOIN users u ON u.id=r.user_id
                    WHERE rm.hotel_id=?' . $range('r.created_at') . ' ORDER BY r.created_at DESC';
            break;
        case 'payments':
            $head = ['Payment ID', 'Booking ID', 'Guest', 'Room', 'Transaction ID', 'Provider', 'Amount', 'Currency', 'Status', 'Created at', 'Paid at'];
            $sql = 'SELECT p.id, p.reservation_id, u.name, rm.room_number, p.transaction_id, p.provider, p.amount, p.currency, p.status, p.created_at, p.paid_at
                    FROM payments p JOIN reservations r ON r.id=p.reservation_id JOIN rooms rm ON rm.id=r.room_id LEFT JOIN users u ON u.id=r.user_id
                    WHERE rm.hotel_id=?' . $range('p.created_at') . ' ORDER BY p.created_at DESC';
            break;
        case 'rooms':
            $head = ['Room', 'Type', 'Capacity', 'Price / night (USD)', 'Status', 'Added'];
            $sql = 'SELECT room_number, room_type, capacity, price, status, created_at FROM rooms WHERE hotel_id=? ORDER BY room_number';
            break;
        default: // monthly
            $head = ['Month', 'Bookings', 'Cancelled', 'Booked nights', 'Revenue excl. cancelled (USD)', 'Paid revenue (USD)'];
            $sql = "SELECT DATE_FORMAT(r.created_at,'%Y-%m') m, COUNT(*) bookings, SUM(r.status='cancelled') cancelled,
                           COALESCE(SUM(CASE WHEN r.status<>'cancelled' THEN GREATEST(DATEDIFF(r.check_out,r.check_in),1) ELSE 0 END),0) nights,
                           COALESCE(SUM(CASE WHEN r.status<>'cancelled' THEN r.total_amount ELSE 0 END),0) revenue,
                           COALESCE(SUM(CASE WHEN r.payment_status='paid' THEN r.total_amount ELSE 0 END),0) paid
                    FROM reservations r JOIN rooms rm ON rm.id=r.room_id
                    WHERE rm.hotel_id=?" . $range('r.created_at') . ' GROUP BY m ORDER BY m DESC';
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($type === 'rooms' ? [$hotelId] : $params);

    $slug = trim((string)preg_replace('/[^a-z0-9]+/i', '-', $hotelName), '-') ?: 'hotel';
    $file = sprintf('%s_%s_%s.csv', $type, strtolower($slug), date('Ymd_His'));

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Khmer/accents correctly
    fputcsv($out, $head, ',', '"', '\\');
    while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
        fputcsv($out, array_map('wbReportCell', $row), ',', '"', '\\');
    }
    fclose($out);
    exit;
}

/** Download form; works inside both the manager and staff layouts. */
function wbReportForm(array $allowedTypes): void
{
    $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    ?>
<form method="get" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap">
    <label style="display:flex;flex-direction:column;gap:6px;font-weight:700;font-size:12px">Report
        <select name="download" required style="min-width:260px">
            <?php foreach ($allowedTypes as $key => $label): ?><option value="<?= $e($key) ?>"><?= $e($label) ?></option><?php endforeach; ?>
        </select>
    </label>
    <label style="display:flex;flex-direction:column;gap:6px;font-weight:700;font-size:12px">From
        <input type="date" name="from" value="<?= $e((string)($_GET['from'] ?? '')) ?>">
    </label>
    <label style="display:flex;flex-direction:column;gap:6px;font-weight:700;font-size:12px">To
        <input type="date" name="to" value="<?= $e((string)($_GET['to'] ?? '')) ?>">
    </label>
    <button class="btn" type="submit"><i class="fa-solid fa-file-arrow-down"></i> Download CSV</button>
</form>
<p style="color:#697586;font-size:12px;margin:10px 0 0">Leave the dates empty to include all records. The file opens in Excel or Google Sheets and only contains your hotel's data. Dates filter by the date the record was created.</p>
<?php
}
