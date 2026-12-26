<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Models\Order;
use Illuminate\Support\Str;

class RazorpayGateway implements PaymentGatewayInterface
{
    public function gatewayName(): string
    {
        return 'razorpay';
    }

    public function createPaymentOrder(Order $order): array
    {
        $gatewayOrderId = 'order_' . Str::random(14);

        return [
            'gateway_order_id' => $gatewayOrderId,
            'checkout_url' => "https://checkout.razorpay.com/v1/checkout.js?order_id={$gatewayOrderId}",
            'raw' => [
                'id' => $gatewayOrderId,
                'entity' => 'order',
                'amount' => $order->amount_paise,
                'currency' => $order->currency,
                'receipt' => $order->order_number,
                'status' => 'created',
            ],
        ];
    }

    public function verifyWebhookSignature(string $rawBody, array $headers, array $payload): bool
    {
        $signature = $headers['x-razorpay-signature'] ?? '';
        $secret = (string) config('payflow.payments.razorpay.webhook_secret');

        if ($signature === '' || $secret === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, $signature);
    }

    public function parseWebhook(array $payload): array
    {
        $entity = $payload['payload']['payment']['entity'] ?? [];
        $event = (string) ($payload['event'] ?? 'payment.unknown');

        $status = match ($event) {
            'payment.captured', 'order.paid' => 'captured',
            'payment.authorized' => 'authorized',
            'payment.failed' => 'failed',
            default => 'initiated',
        };

        return [
            'event_id' => (string) ($payload['event_id'] ?? ($entity['id'] ?? Str::uuid()->toString())),
            'event_type' => $event,
            'gateway_order_id' => $entity['order_id'] ?? null,
            'gateway_payment_id' => $entity['id'] ?? null,
            'status' => $status,
        ];
    }
}
