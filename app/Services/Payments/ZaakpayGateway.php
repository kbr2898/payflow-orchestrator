<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Models\Order;
use Illuminate\Support\Str;

class ZaakpayGateway implements PaymentGatewayInterface
{
    public function gatewayName(): string
    {
        return 'zaakpay';
    }

    public function createPaymentOrder(Order $order): array
    {
        $gatewayOrderId = 'ZP_' . strtoupper(Str::random(12));

        return [
            'gateway_order_id' => $gatewayOrderId,
            'checkout_url' => "https://api.zaakpay.com/api/paymentTransact/V8?orderId={$gatewayOrderId}",
            'raw' => [
                'orderId' => $gatewayOrderId,
                'amount' => $order->amount_paise,
                'currency' => $order->currency,
                'status' => 'INITIATED',
            ],
        ];
    }

    public function verifyWebhookSignature(string $rawBody, array $headers, array $payload): bool
    {
        $signature = $headers['x-zaakpay-signature'] ?? '';
        $secret = (string) config('payflow.payments.zaakpay.secret_key');

        if ($signature === '' || $secret === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, $signature);
    }

    public function parseWebhook(array $payload): array
    {
        $responseCode = (string) ($payload['responseCode'] ?? '000');

        $status = match ($responseCode) {
            '100' => 'captured',
            '400', '402', '500' => 'failed',
            default => 'initiated',
        };

        return [
            'event_id' => (string) ($payload['event_id'] ?? ($payload['pgTransId'] ?? Str::uuid()->toString())),
            'event_type' => 'zaakpay.response.' . $responseCode,
            'gateway_order_id' => $payload['orderId'] ?? null,
            'gateway_payment_id' => $payload['pgTransId'] ?? null,
            'status' => $status,
        ];
    }
}
