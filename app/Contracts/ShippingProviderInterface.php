<?php

namespace App\Contracts;

use App\Models\Order;

interface ShippingProviderInterface
{
    public function providerName(): string;

    /**
     * Dispatch a shipment for a paid order.
     *
     * @return array{awb_number: string, courier_name: string, status: string, raw: array}
     */
    public function createShipment(Order $order): array;

    /**
     * Verify incoming shipping webhook authenticity.
     */
    public function verifyWebhook(string $rawBody, array $headers): bool;

    /**
     * Parse shipping tracking webhook payload.
     *
     * @return array{event_id: string, awb_number: ?string, status: string, location: ?string}
     */
    public function parseTrackingWebhook(array $payload): array;
}
