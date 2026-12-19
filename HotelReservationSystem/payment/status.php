<?php

declare(strict_types=1);

if (
    session_status()
    === PHP_SESSION_NONE
) {
    session_start();
}

header(
    'Content-Type: application/json; charset=utf-8'
);

require_once dirname(__DIR__)
    . '/config/database.php';

if (
    !isset(
        $_SESSION['user']
    )
) {

    http_response_code(401);

    echo json_encode([
        'success' => false,
        'message' =>
            'Authentication required.'
    ]);

    exit;
}

$userId =
    (int)(
        $_SESSION[
            'user'
        ]['id']
        ?? 0
    );

$transactionId =
    trim(
        (string)(
            $_GET[
                'transaction_id'
            ]
            ?? ''
        )
    );

if (
    $transactionId === ''
) {

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' =>
            'Transaction ID is required.'
    ]);

    exit;
}

try {

    $stmt =
        $pdo->prepare("
            SELECT

                p.id,
                p.reservation_id,
                p.transaction_id,
                p.amount,
                p.currency,
                p.provider,
                p.status,
                p.created_at,
                p.paid_at

            FROM payments p

            INNER JOIN reservations r
                ON r.id =
                    p.reservation_id

            WHERE
                p.transaction_id = ?

            AND
                r.user_id = ?

            LIMIT 1
        ");

    $stmt->execute([
        $transactionId,
        $userId
    ]);

    $payment =
        $stmt->fetch(
            PDO::FETCH_ASSOC
        );

    if (!$payment) {

        http_response_code(404);

        echo json_encode([
            'success' => false,
            'message' =>
                'Payment not found.'
        ]);

        exit;
    }

    echo json_encode([

        'success' => true,

        'payment' =>
            $payment
    ]);

} catch (Throwable $e) {

    http_response_code(500);

    echo json_encode([

        'success' => false,

        'message' =>
            $e->getMessage()
    ]);
}