<?php

declare(strict_types=1);

interface PaymentProvider
{
    public function createPayment(
        string $transactionId,
        float $amount,
        string $currency,
        array $metadata = []
    ): array;

    public function verifyPayment(
        string $transactionId,
        float $expectedAmount,
        string $currency
    ): array;

    public function getStatus(
        string $transactionId
    ): array;
}
