<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require dirname(__DIR__) . '/config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function notifyJson(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$userId = (int) ($_SESSION['user']['id'] ?? 0);

if ($userId < 1) {
    notifyJson(['ok' => false, 'message' => 'Please sign in again.'], 401);
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Cross-site forms cannot set this header, so it blocks CSRF.
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') {
            notifyJson(['ok' => false, 'message' => 'Invalid request.'], 419);
        }

        $id = (int) ($_POST['id'] ?? 0);

        if ($id > 0) {
            $pdo->prepare(
                'UPDATE notifications
                 SET read_at = COALESCE(read_at, NOW())
                 WHERE user_id = ? AND id = ?'
            )->execute([$userId, $id]);
        } else {
            $pdo->prepare(
                'UPDATE notifications
                 SET read_at = NOW()
                 WHERE user_id = ? AND read_at IS NULL'
            )->execute([$userId]);
        }
    }

    $list = $pdo->prepare(
        'SELECT id, title, message, reservation_id, read_at, created_at
         FROM notifications
         WHERE user_id = ?
         ORDER BY id DESC
         LIMIT 20'
    );
    $list->execute([$userId]);

    $items = [];

    foreach ($list->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $reservationId = (int) ($row['reservation_id'] ?? 0);
        $title = (string) $row['title'];

        $items[] = [
            'id'             => (int) $row['id'],
            'title'          => $title,
            'message'        => (string) $row['message'],
            'reservation_id' => $reservationId,
            'read'           => $row['read_at'] !== null,
            'created_at'     => date('c', (int) strtotime((string) $row['created_at'])),
            'url'            => $reservationId > 0
                ? (stripos($title, 'payment') !== false
                    ? 'bank_payment.php?reservation_id=' . $reservationId
                    : 'reservations.php')
                : 'reservations.php',
        ];
    }

    $count = $pdo->prepare(
        'SELECT COUNT(*) FROM notifications
         WHERE user_id = ? AND read_at IS NULL'
    );
    $count->execute([$userId]);

    notifyJson([
        'ok'     => true,
        'unread' => (int) $count->fetchColumn(),
        'items'  => $items,
    ]);
} catch (Throwable $e) {
    error_log('User notifications: ' . $e->getMessage());
    notifyJson(['ok' => false, 'message' => 'Could not load notifications.'], 500);
}
