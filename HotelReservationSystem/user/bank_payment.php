<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require dirname(__DIR__) . '/config/database.php';
require dirname(__DIR__) . '/includes/auth.php';

requireLogin();

$u = wbActor($pdo, (int) $_SESSION['user']['id']);
$id = (int) ($_GET['reservation_id'] ?? $_POST['reservation_id'] ?? 0);
$error = '';

try {
    $r = wbReservation($pdo, $id, $u);
} catch (Throwable $e) {
    http_response_code(404);
    exit('Booking not found.');
}

/**
 * Older databases still have card_last4. Rename it to account_number once,
 * so the page keeps working even before upgrade-existing.sql is run.
 */
function ensureAccountColumn(PDO $pdo): void
{
    try {
        $has = $pdo->query("SHOW COLUMNS FROM payments LIKE 'account_number'")->fetch();

        if (!$has) {
            $old = $pdo->query("SHOW COLUMNS FROM payments LIKE 'card_last4'")->fetch();

            $pdo->exec(
                $old
                    ? "ALTER TABLE payments
                       CHANGE card_last4 account_number VARCHAR(30) DEFAULT NULL"
                    : "ALTER TABLE payments
                       ADD COLUMN account_number VARCHAR(30) DEFAULT NULL AFTER provider"
            );
        }
    } catch (Throwable $e) {
        error_log('Payments account_number column: ' . $e->getMessage());
    }
}

ensureAccountColumn($pdo);

if (empty($_SESSION['bank_csrf'])) {
    $_SESSION['bank_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        wbAssert(
            hash_equals(
                $_SESSION['bank_csrf'],
                (string) ($_POST['csrf'] ?? '')
            ),
            'Invalid form request',
            419
        );

        $bank = (string) ($_POST['bank'] ?? '');
        $account = preg_replace(
            '/[\s-]+/',
            '',
            (string) ($_POST['account_number'] ?? '')
        );

        wbAssert(
            in_array($bank, ['aba', 'acleda', 'wing'], true)
            && preg_match('/^[0-9]{6,20}$/D', (string) $account),
            'Select a bank and enter your account number (6 to 20 digits)',
            422
        );

        wbAssert(
            is_numeric($_POST['amount'] ?? '')
            && abs((float) $_POST['amount'] - (float) $r['total_amount']) < 0.005,
            'Amount must match the booking total',
            422
        );

        wbTransaction($pdo, function () use ($pdo, $id, $u, $bank, $account) {
            $r = wbReservation($pdo, $id, $u, true);

            wbAssert(
                !in_array($r['status'], ['cancelled', 'checked_out'], true)
                && $r['payment_status'] !== 'paid',
                'This booking does not accept payment'
            );

            $q = $pdo->prepare(
                "SELECT id FROM payments
                 WHERE reservation_id = ? AND status = 'pending'"
            );
            $q->execute([$id]);

            if ($q->fetch()) {
                return;
            }

            $tran = 'WB-' . $id . '-' . strtoupper(bin2hex(random_bytes(6)));

            $pdo->prepare(
                "INSERT INTO payments
                (reservation_id, transaction_id, amount, currency, provider, account_number, status)
                VALUES (?, ?, ?, 'USD', ?, ?, 'pending')"
            )->execute([
                $id,
                $tran,
                $r['total_amount'],
                $bank,
                $account
            ]);

            $pid = (int) $pdo->lastInsertId();

            $pdo->prepare(
                "UPDATE reservations
                 SET payment_status = 'pending',
                     payment_method = ?,
                     transaction_id = ?
                 WHERE id = ?"
            )->execute([$bank, $tran, $id]);

            wbNotifyDesk(
                $pdo,
                $r['hotel_id'],
                'desk:payment:' . $pid,
                'Payment review needed',
                'Check bank payment for reservation #' . $id . '.',
                $id
            );
        });

        header('Location: bank_payment.php?reservation_id=' . $id);
        exit;

    } catch (Throwable $e) {
        $error = $e instanceof WbDomainError
            ? $e->getMessage()
            : 'Could not submit payment request.';
    }
}

$q = $pdo->prepare(
    'SELECT * FROM payments WHERE reservation_id = ? ORDER BY id DESC LIMIT 1'
);
$q->execute([$id]);
$p = $q->fetch();

function be($x): string
{
    return htmlspecialchars((string) $x, ENT_QUOTES, 'UTF-8');
}

function groupDigits(?string $digits): string
{
    $digits = preg_replace('/\D+/', '', (string) $digits);

    return trim(chunk_split((string) $digits, 4, ' '));
}

$bankNames = [
    'aba' => 'ABA Bank',
    'acleda' => 'ACLEDA Bank',
    'wing' => 'Wing Bank'
];

$paymentPending = $p && $p['status'] === 'pending';
$paymentPaid = $r['payment_status'] === 'paid';
$bookingClosed = in_array($r['status'], ['cancelled', 'checked_out'], true);

$pendingAccount = '';
if ($p) {
    $pendingAccount = (string) ($p['account_number'] ?? '');
    $pendingAccount = groupDigits($pendingAccount);
}

$nights = max(
    1,
    (int) round(
        (strtotime((string) $r['check_out']) - strtotime((string) $r['check_in'])) / 86400
    )
);
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bank Payment | We Booking</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <script>
    // Same key as the rest of the app, applied before first paint.
    try {
        var t = localStorage.getItem("wb-theme") || localStorage.getItem("travelora-theme") || "light";
        if (t === "dark") document.documentElement.classList.add("dark");
    } catch (e) {}
    </script>

    <style>
    :root {
        --primary: #2563eb;
        --primary-dark: #1d4ed8;
        --primary-soft: #eff6ff;
        --text: #0f172a;
        --muted: #64748b;
        --border: #e2e8f0;
        --bg: #f1f5f9;
        --surface: #ffffff;
        --surface-2: #f8fafc;
        --green: #16a34a;
        --green-soft: #f0fdf4;
        --orange: #b45309;
        --orange-soft: #fffbeb;
        --red: #dc2626;
        --red-soft: #fef2f2;
        --radius: 22px;
        --shadow: 0 18px 50px rgba(15, 23, 42, .08);
    }

    html.dark {
        color-scheme: dark;
        --primary-soft: #16264a;
        --text: #f1f5f9;
        --muted: #94a3b8;
        --border: #26334a;
        --bg: #0b1220;
        --surface: #111a2e;
        --surface-2: #0d1526;
        --green: #4ade80;
        --green-soft: #0b2e22;
        --orange: #fbbf24;
        --orange-soft: #33280c;
        --red: #f87171;
        --red-soft: #381518;
        --shadow: 0 18px 50px rgba(0, 0, 0, .4);
    }

    * {
        box-sizing: border-box;
    }

    body {
        margin: 0;
        min-height: 100vh;
        font-family: "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        color: var(--text);
        background: var(--bg);
        transition: background-color .25s, color .25s;
    }

    button,
    input {
        font: inherit;
    }

    a {
        color: var(--primary);
        text-decoration: none;
    }

    .page {
        width: min(100% - 32px, 760px);
        margin: 0 auto;
        padding: 28px 0 60px;
    }

    .topbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 26px;
    }

    .topbar-right {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .back-link,
    .theme-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        height: 42px;
        padding: 0 15px;
        color: var(--text);
        font-size: 13.5px;
        font-weight: 700;
        cursor: pointer;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 13px;
        transition: .2s;
    }

    .theme-btn {
        width: 42px;
        padding: 0;
        justify-content: center;
    }

    .back-link:hover,
    .theme-btn:hover {
        color: var(--primary);
        border-color: var(--primary);
    }

    .brand {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 16px;
        font-weight: 800;
    }

    .brand-logo {
        width: 40px;
        height: 40px;
        object-fit: contain;
        border-radius: 11px;
    }

    .heading {
        margin-bottom: 20px;
    }

    .heading h1 {
        margin: 0 0 6px;
        font-size: clamp(26px, 5vw, 34px);
        letter-spacing: -1px;
        line-height: 1.15;
    }

    .heading p {
        margin: 0;
        color: var(--muted);
        font-size: 14px;
        line-height: 1.6;
    }

    /* Booking ticket */

    .ticket {
        position: relative;
        overflow: hidden;
        display: grid;
        grid-template-columns: 1fr auto;
        gap: 18px;
        align-items: end;
        padding: 26px;
        margin-bottom: 18px;
        color: #fff;
        background: linear-gradient(125deg, #2563eb, #1e3a8a);
        border-radius: var(--radius);
        box-shadow: var(--shadow);
    }

    .ticket::after {
        content: "";
        position: absolute;
        right: -70px;
        top: -110px;
        width: 240px;
        height: 240px;
        border: 36px solid rgba(255, 255, 255, .08);
        border-radius: 50%;
        pointer-events: none;
    }

    .ticket-hotel {
        font-size: 17px;
        font-weight: 800;
        letter-spacing: -.3px;
    }

    .ticket-meta {
        margin-top: 8px;
        display: flex;
        flex-wrap: wrap;
        gap: 6px 14px;
        font-size: 13px;
        color: rgba(255, 255, 255, .82);
    }

    .ticket-total {
        position: relative;
        z-index: 1;
        text-align: right;
    }

    .ticket-total small {
        display: block;
        font-size: 12px;
        font-weight: 600;
        color: rgba(255, 255, 255, .7);
    }

    .ticket-total strong {
        display: block;
        margin-top: 2px;
        font-size: clamp(32px, 7vw, 42px);
        letter-spacing: -1.4px;
        line-height: 1.1;
    }

    .payment-card {
        padding: 26px;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius);
        box-shadow: var(--shadow);
    }

    .step {
        padding-bottom: 24px;
        margin-bottom: 24px;
        border-bottom: 1px solid var(--border);
    }

    .step:last-of-type {
        border-bottom: 0;
        margin-bottom: 0;
        padding-bottom: 0;
    }

    .step-head {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 14px;
    }

    .step-num {
        flex: 0 0 auto;
        width: 30px;
        height: 30px;
        display: grid;
        place-items: center;
        border-radius: 50%;
        font-size: 13px;
        font-weight: 800;
        color: var(--primary);
        background: var(--primary-soft);
    }

    .step-head h2 {
        margin: 0;
        font-size: 16px;
        letter-spacing: -.2px;
    }

    .step-head p {
        margin: 2px 0 0;
        font-size: 12.5px;
        color: var(--muted);
    }

    .error-message {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 13px 15px;
        margin-bottom: 20px;
        color: var(--red);
        background: var(--red-soft);
        border: 1px solid color-mix(in srgb, var(--red) 30%, transparent);
        border-radius: 14px;
        font-size: 13px;
        font-weight: 600;
        line-height: 1.5;
    }

    /* Banks */

    .bank-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
    }

    .bank-option {
        position: relative;
        min-width: 0;
    }

    .bank-option input {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }

    .bank-option label {
        position: relative;
        min-height: 112px;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 11px;
        padding: 14px 8px;
        cursor: pointer;
        text-align: center;
        background: var(--surface-2);
        border: 1.5px solid var(--border);
        border-radius: 18px;
        transition: .18s ease;
    }

    .bank-option label:hover {
        border-color: var(--primary);
    }

    .bank-option input:checked+label {
        background: var(--primary-soft);
        border-color: var(--primary);
        box-shadow: 0 0 0 4px rgba(37, 99, 235, .12);
    }

    .bank-option input:checked+label::after {
        content: "✓";
        position: absolute;
        top: 8px;
        right: 8px;
        width: 20px;
        height: 20px;
        display: grid;
        place-items: center;
        border-radius: 50%;
        font-size: 11px;
        font-weight: 800;
        color: #fff;
        background: var(--primary);
    }

    .bank-option input:focus-visible+label {
        outline: 3px solid var(--primary);
        outline-offset: 3px;
    }

    .bank-logo {
        width: 48px;
        height: 40px;
        display: grid;
        place-items: center;
        border-radius: 12px;
        font-size: 11px;
        font-weight: 800;
        color: #fff;
    }

    .bank-aba {
        background: #0f4c81;
    }

    .bank-acleda {
        background: #1d4f91;
    }

    .bank-wing {
        background: #78b928;
    }

    .bank-name {
        font-size: 12.5px;
        font-weight: 700;
    }

    /* Fields */

    .field {
        position: relative;
    }

    .field input {
        width: 100%;
        min-height: 56px;
        padding: 14px 16px;
        color: var(--text);
        background: var(--surface-2);
        border: 1.5px solid var(--border);
        border-radius: 14px;
        outline: none;
        transition: .18s;
    }

    .field input:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 4px rgba(37, 99, 235, .12);
    }

    .field input[readonly] {
        color: var(--primary);
        font-weight: 800;
        cursor: default;
    }

    .field.account input {
        padding-left: 48px;
        font-size: 18px;
        font-weight: 700;
        letter-spacing: 1.5px;
        font-variant-numeric: tabular-nums;
    }

    .field.account input::placeholder {
        font-weight: 500;
        letter-spacing: 0;
        font-size: 15px;
        color: var(--muted);
    }

    .field-icon {
        position: absolute;
        left: 16px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--muted);
        pointer-events: none;
    }

    .field.amount input {
        padding-left: 36px;
        font-size: 18px;
    }

    .field.amount::before {
        content: "$";
        position: absolute;
        left: 16px;
        top: 50%;
        transform: translateY(-50%);
        font-weight: 800;
        color: var(--primary);
    }

    .hint {
        margin-top: 8px;
        font-size: 12px;
        line-height: 1.5;
        color: var(--muted);
    }

    .submit-btn {
        width: 100%;
        min-height: 56px;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        margin-top: 26px;
        color: #fff;
        font-size: 15px;
        font-weight: 800;
        cursor: pointer;
        background: linear-gradient(110deg, #2563eb, #1d4ed8);
        border: 0;
        border-radius: 16px;
        box-shadow: 0 10px 24px rgba(37, 99, 235, .28);
        transition: .2s;
    }

    .submit-btn:hover {
        transform: translateY(-2px);
    }

    .submit-btn:disabled {
        opacity: .6;
        cursor: wait;
        transform: none;
    }

    .security-note {
        display: flex;
        gap: 12px;
        margin-top: 18px;
        padding: 14px 16px;
        color: var(--muted);
        background: var(--surface-2);
        border: 1px solid var(--border);
        border-radius: 14px;
        font-size: 12px;
        line-height: 1.65;
    }

    .security-note strong {
        color: var(--text);
    }

    /* Status panels */

    .status-panel {
        padding: 28px 22px;
        text-align: center;
        border-radius: 18px;
    }

    .status-icon {
        width: 60px;
        height: 60px;
        display: grid;
        place-items: center;
        margin: 0 auto 14px;
        border-radius: 50%;
        font-size: 26px;
        font-weight: 800;
        color: #fff;
    }

    .status-panel h2 {
        margin: 0 0 8px;
        font-size: 20px;
        letter-spacing: -.4px;
    }

    .status-panel p {
        margin: 0 auto;
        max-width: 460px;
        font-size: 13.5px;
        line-height: 1.7;
    }

    .status-paid {
        color: var(--green);
        background: var(--green-soft);
    }

    .status-paid .status-icon {
        background: #16a34a;
    }

    .status-pending {
        color: var(--orange);
        background: var(--orange-soft);
    }

    .status-pending .status-icon {
        background: #d97706;
    }

    .status-closed {
        color: var(--red);
        background: var(--red-soft);
    }

    .status-closed .status-icon {
        background: #dc2626;
    }

    .receipt {
        margin: 20px auto 0;
        max-width: 440px;
        padding: 6px 16px;
        text-align: left;
        color: var(--text);
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 14px;
    }

    .receipt div {
        display: flex;
        justify-content: space-between;
        gap: 16px;
        padding: 11px 0;
        font-size: 13px;
        border-bottom: 1px dashed var(--border);
    }

    .receipt div:last-child {
        border-bottom: 0;
    }

    .receipt span {
        color: var(--muted);
    }

    .receipt strong {
        text-align: right;
        overflow-wrap: anywhere;
    }

    .refresh-note {
        margin-top: 16px;
        text-align: center;
        font-size: 12px;
        color: var(--muted);
    }

    .footer {
        margin-top: 22px;
        text-align: center;
        font-size: 11.5px;
        line-height: 1.7;
        color: var(--muted);
    }

    @media (max-width: 560px) {
        .page {
            width: min(100% - 22px, 760px);
            padding-top: 16px;
        }

        .brand span {
            display: none;
        }

        .ticket {
            grid-template-columns: 1fr;
            padding: 22px;
        }

        .ticket-total {
            text-align: left;
        }

        .payment-card {
            padding: 20px;
        }

        .bank-grid {
            gap: 8px;
        }

        .bank-option label {
            min-height: 100px;
            padding: 12px 4px;
        }

        .bank-name {
            font-size: 11px;
        }
    }

    @media (prefers-reduced-motion: reduce) {

        *,
        *::before,
        *::after {
            transition: none !important;
            animation: none !important;
        }
    }
    </style>
</head>

<body>

    <main class="page">

        <header class="topbar">
            <a class="back-link" href="reservations.php">
                <span aria-hidden="true">←</span>
                My Bookings
            </a>

            <div class="topbar-right">
                <div class="brand">
                    <img src="../assets/images/Logo-app.png" alt="We Booking logo" class="brand-logo">
                    <span>We Booking</span>
                </div>

                <button type="button" class="theme-btn" id="themeBtn" aria-label="Switch to dark mode">
                    <span id="themeIcon" aria-hidden="true">☾</span>
                </button>
            </div>
        </header>

        <section class="heading">
            <h1>Complete your payment</h1>
            <p>Transfer the total to the hotel, then send us your bank and account number so the hotel can verify it.
            </p>
        </section>

        <section class="ticket">
            <div>
                <div class="ticket-hotel"><?= be($r['hotel_name']) ?></div>
                <div class="ticket-meta">
                    <span><?= be($r['check_in']) ?> → <?= be($r['check_out']) ?></span>
                    <span><?= $nights ?> night<?= $nights > 1 ? 's' : '' ?></span>
                    <span>Reservation #<?= $id ?></span>
                </div>
            </div>

            <div class="ticket-total">
                <small>Total due (USD)</small>
                <strong>$<?= number_format((float) $r['total_amount'], 2) ?></strong>
            </div>
        </section>

        <section class="payment-card">

            <?php if ($error): ?>
            <div class="error-message" role="alert">
                <span aria-hidden="true">!</span>
                <span><?= be($error) ?></span>
            </div>
            <?php endif; ?>

            <?php if ($paymentPaid): ?>

            <div class="status-panel status-paid">
                <div class="status-icon">✓</div>
                <h2>Payment confirmed</h2>
                <p>The hotel has confirmed your payment. Thank you for booking with We Booking.</p>
            </div>

            <?php elseif ($paymentPending): ?>

            <div class="status-panel status-pending">
                <div class="status-icon">⌛</div>
                <h2>Waiting for hotel approval</h2>
                <p>Your payment details were sent. A manager or staff member will verify the transfer shortly.</p>

                <div class="receipt">
                    <div>
                        <span>Bank</span>
                        <strong><?= be($bankNames[$p['provider']] ?? strtoupper((string) $p['provider'])) ?></strong>
                    </div>
                    <div>
                        <span>Account number</span>
                        <strong><?= be($pendingAccount !== '' ? $pendingAccount : '—') ?></strong>
                    </div>
                    <div>
                        <span>Amount</span>
                        <strong>$<?= number_format((float) $p['amount'], 2) ?></strong>
                    </div>
                    <div>
                        <span>Transaction</span>
                        <strong><?= be($p['transaction_id']) ?></strong>
                    </div>
                </div>
            </div>

            <p class="refresh-note">This page checks the payment status automatically.</p>

            <script>
            setTimeout(() => location.reload(), 6000);
            </script>

            <?php elseif ($bookingClosed): ?>

            <div class="status-panel status-closed">
                <div class="status-icon">!</div>
                <h2>Payment unavailable</h2>
                <p>This booking is cancelled or checked out, so it no longer accepts payment.</p>
            </div>

            <?php else: ?>

            <form method="post" id="payForm" novalidate>
                <input type="hidden" name="csrf" value="<?= be($_SESSION['bank_csrf']) ?>">
                <input type="hidden" name="reservation_id" value="<?= $id ?>">

                <div class="step">
                    <div class="step-head">
                        <span class="step-num">1</span>
                        <div>
                            <h2>Choose your bank</h2>
                            <p>The bank you paid from.</p>
                        </div>
                    </div>

                    <div class="bank-grid">
                        <?php foreach (['aba' => 'ABA', 'acleda' => 'ACLEDA', 'wing' => 'WING'] as $key => $short): ?>
                        <div class="bank-option">
                            <input type="radio" id="bank-<?= $key ?>" name="bank" value="<?= $key ?>"
                                <?= (($_POST['bank'] ?? '') === $key) ? 'checked' : '' ?> required>
                            <label for="bank-<?= $key ?>">
                                <span class="bank-logo bank-<?= $key ?>"><?= $short ?></span>
                                <span class="bank-name"><?= be($bankNames[$key]) ?></span>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="step">
                    <div class="step-head">
                        <span class="step-num">2</span>
                        <div>
                            <h2>Account number</h2>
                            <p>The hotel uses it to find your transfer.</p>
                        </div>
                    </div>

                    <div class="field account">
                        <svg class="field-icon" width="20" height="20" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                            aria-hidden="true">
                            <rect x="2" y="5" width="20" height="14" rx="3" />
                            <path d="M2 10h20M6 15h4" />
                        </svg>
                        <input id="account_number" name="account_number" type="text" inputmode="numeric"
                            autocomplete="off" maxlength="26" placeholder="Enter your account number"
                            value="<?= be($_POST['account_number'] ?? '') ?>" aria-describedby="accountHint" required>
                    </div>

                    <div class="hint" id="accountHint">Digits only, 6 to 20 numbers. Spaces are added for you.</div>
                </div>

                <div class="step">
                    <div class="step-head">
                        <span class="step-num">3</span>
                        <div>
                            <h2>Amount</h2>
                            <p>Fixed to your booking total.</p>
                        </div>
                    </div>

                    <div class="field amount">
                        <input id="amount" name="amount" type="number" min="0.01" step="0.01"
                            value="<?= number_format((float) $r['total_amount'], 2, '.', '') ?>" readonly required
                            aria-label="Payment amount in USD">
                    </div>
                </div>

                <button class="submit-btn" type="submit" id="submitBtn">
                    Submit for hotel approval
                    <span aria-hidden="true">→</span>
                </button>

                <div class="security-note">
                    <span aria-hidden="true">🔒</span>
                    <span>
                        <strong>Keep your account safe.</strong>
                        This form only sends a payment request for the hotel to verify. It never moves money.
                        Do not enter your PIN, password, OTP or CVV.
                    </span>
                </div>
            </form>

            <?php endif; ?>

        </section>

        <footer class="footer">
            © <?= date('Y') ?> We Booking. All rights reserved.
        </footer>

    </main>

    <script>
    (function() {
        const root = document.documentElement;
        const themeBtn = document.getElementById("themeBtn");
        const themeIcon = document.getElementById("themeIcon");

        function paintTheme() {
            const dark = root.classList.contains("dark");
            themeIcon.textContent = dark ? "☀" : "☾";
            themeBtn.setAttribute("aria-label", dark ? "Switch to light mode" : "Switch to dark mode");
        }

        paintTheme();

        themeBtn.addEventListener("click", function() {
            const dark = root.classList.toggle("dark");
            try {
                localStorage.setItem("wb-theme", dark ? "dark" : "light");
            } catch (e) {}
            paintTheme();
        });

        const account = document.getElementById("account_number");
        const form = document.getElementById("payForm");
        const submit = document.getElementById("submitBtn");

        if (!account || !form) return;

        function group(value) {
            return value.replace(/\D/g, "").slice(0, 20).replace(/(.{4})/g, "$1 ").trim();
        }

        account.addEventListener("input", function() {
            this.value = group(this.value);
            this.setCustomValidity("");
        });

        account.value = group(account.value);

        form.addEventListener("submit", function(event) {
            const digits = account.value.replace(/\D/g, "");

            if (!form.querySelector('input[name="bank"]:checked')) {
                event.preventDefault();
                form.querySelector(".bank-grid").scrollIntoView({ behavior: "smooth", block: "center" });
                return;
            }

            if (digits.length < 6 || digits.length > 20) {
                event.preventDefault();
                account.setCustomValidity("Enter 6 to 20 digits.");
                account.reportValidity();
                return;
            }

            submit.disabled = true;
        });
    })();
    </script>

</body>

</html>
