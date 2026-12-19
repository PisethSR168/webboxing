<?php

declare(strict_types=1);

interface PaymentProvider
{
    /**
     * Create payment.
     */
    public function createPayment(
        string $transactionId,
        float $amount,
        string $currency,
        array $metadata = []
    ): array;

    /**
     * Verify payment directly with provider.
     */
    public function verifyPayment(
        string $transactionId,
        float $expectedAmount,
        string $currency
    ): array;

    /**
     * Query transaction status.
     */
    public function getStatus(
        string $transactionId
    ): array;

    /**
     * Generate official provider deep link.
     */
    public function generateDeepLink(
        string $transactionId,
        float $amount,
        string $currency
    ): array;

    /**
     * Verify webhook authenticity.
     */
    public function verifyWebhook(
        string $payload,
        array $headers
    ): bool;
}