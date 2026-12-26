<?php

namespace App\Contracts;

use App\Models\Order;

interface PaymentGatewayInterface
{
    public function gatewayName(): string;

    /**
     * Create a payment order/intent at the gateway.
     *
     * @return array{gateway_order_id: string, checkout_url: string, raw: array}
     */
    public function createPaymentOrder(Order $order): array;

    /**
     * Verify incoming webhook signature/checksum.
     */
    public function verifyWebhookSignature(string $rawBody, array $headers, array $payload): bool;

    /**
     * Normalize incoming webhook payload into a canonical structure.
     *
     * @return array{
     *   event_id: string,
     *   event_type: string,
     *   gateway_order_id: ?string,
     *   gateway_payment_id: ?string,
     *   status: string
     * }
     */
    public function parseWebhook(array $payload): array;
}
