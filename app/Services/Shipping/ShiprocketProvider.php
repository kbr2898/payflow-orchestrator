<?php

namespace App\Services\Shipping;

use App\Contracts\ShippingProviderInterface;
use App\Models\Order;
use Illuminate\Support\Str;

class ShiprocketProvider implements ShippingProviderInterface
{
    public function providerName(): string
    {
        return 'shiprocket';
    }

    public function createShipment(Order $order): array
    {
        $awb = 'SR' . strtoupper(Str::random(10));

        return [
            'awb_number' => $awb,
            'courier_name' => 'Delhivery Surface',
            'status' => 'created',
            'raw' => [
                'order_id' => $order->order_number,
                'awb_code' => $awb,
                'courier_name' => 'Delhivery Surface',
            ],
        ];
    }

    public function verifyWebhook(string $rawBody, array $headers): bool
    {
        $token = $headers['x-api-key'] ?? '';
        $expected = (string) config('payflow.shipping.shiprocket.token');

        return $token !== '' && $expected !== '' && hash_equals($expected, $token);
    }

    public function parseTrackingWebhook(array $payload): array
    {
        $rawStatus = strtoupper((string) ($payload['current_status'] ?? 'IN TRANSIT'));

        $status = match ($rawStatus) {
            'PICKED UP' => 'picked_up',
            'IN TRANSIT' => 'in_transit',
            'OUT FOR DELIVERY' => 'out_for_delivery',
            'DELIVERED' => 'delivered',
            'CANCELED', 'CANCELLED' => 'cancelled',
            default => 'in_transit',
        };

        return [
            'event_id' => (string) ($payload['event_id'] ?? Str::uuid()->toString()),
            'awb_number' => $payload['awb'] ?? null,
            'status' => $status,
            'location' => $payload['location'] ?? null,
        ];
    }
}
