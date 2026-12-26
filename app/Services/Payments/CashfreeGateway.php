<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Models\Order;
use Illuminate\Support\Str;

class CashfreeGateway implements PaymentGatewayInterface
{
    public function gatewayName(): string
    {
        return 'cashfree';
    }

    public function createPaymentOrder(Order $order): array
    {
        $gatewayOrderId = 'cf_ord_' . Str::random(12);

        return [
            'gateway_order_id' => $gatewayOrderId,
            'checkout_url' => "https://payments.cashfree.com/order/#{$gatewayOrderId}",
            'raw' => [
                'cf_order_id' => $gatewayOrderId,
                'order_id' => $order->order_number,
                'order_amount' => $order->amount_paise / 100,
                'order_currency' => $order->currency,
                'order_status' => 'ACTIVE',
            ],
        ];
    }

    public function verifyWebhookSignature(string $rawBody, array $headers, array $payload): bool
    {
        $signature = $headers['x-webhook-signature'] ?? '';
        $timestamp = $headers['x-webhook-timestamp'] ?? '';
        $secret = (string) config('payflow.payments.cashfree.webhook_secret');

        if ($signature === '' || $timestamp === '' || $secret === '') {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', $timestamp . $rawBody, $secret, true));

        return hash_equals($expected, $signature);
    }

    public function parseWebhook(array $payload): array
    {
        $data = $payload['data'] ?? [];
        $order = $data['order'] ?? [];
        $payment = $data['payment'] ?? [];
        $type = (string) ($payload['type'] ?? 'PAYMENT_UNKNOWN');

        $status = match ($type) {
            'PAYMENT_SUCCESS_WEBHOOK' => 'captured',
            'PAYMENT_FAILED_WEBHOOK' => 'failed',
            default => 'initiated',
        };

        return [
            'event_id' => (string) ($payload['event_id'] ?? ($payment['cf_payment_id'] ?? Str::uuid()->toString())),
            'event_type' => $type,
            'gateway_order_id' => $order['cf_order_id'] ?? ($order['order_id'] ?? null),
            'gateway_payment_id' => isset($payment['cf_payment_id']) ? (string) $payment['cf_payment_id'] : null,
            'status' => $status,
        ];
    }
}
