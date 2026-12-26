<?php

namespace App\Services\Shipping;

use App\Contracts\ShippingProviderInterface;
use App\Models\Order;
use Illuminate\Support\Str;

class EkartProvider implements ShippingProviderInterface
{
    public function providerName(): string
    {
        return 'ekart';
    }

    public function createShipment(Order $order): array
    {
        $awb = 'EK' . strtoupper(Str::random(10));

        return [
            'awb_number' => $awb,
            'courier_name' => 'Ekart Logistics',
            'status' => 'created',
            'raw' => [
                'order_reference' => $order->order_number,
                'tracking_id' => $awb,
            ],
        ];
    }

    public function verifyWebhook(string $rawBody, array $headers): bool
    {
        $signature = $headers['x-ekart-signature'] ?? '';
        $secret = (string) config('payflow.shipping.ekart.secret');

        if ($signature === '' || $secret === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
    }

    public function parseTrackingWebhook(array $payload): array
    {
        $rawStatus = strtolower((string) ($payload['status'] ?? 'in_transit'));

        $status = match ($rawStatus) {
            'picked_up', 'in_transit', 'out_for_delivery', 'delivered', 'cancelled' => $rawStatus,
            default => 'in_transit',
        };

        return [
            'event_id' => (string) ($payload['event_id'] ?? Str::uuid()->toString()),
            'awb_number' => $payload['tracking_id'] ?? null,
            'status' => $status,
            'location' => $payload['hub'] ?? null,
        ];
    }
}
