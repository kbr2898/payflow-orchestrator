<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Models\Order;
use Illuminate\Support\Str;

class PhonePeGateway implements PaymentGatewayInterface
{
    public function gatewayName(): string
    {
        return 'phonepe';
    }

    public function createPaymentOrder(Order $order): array
    {
        $gatewayOrderId = 'PP_' . strtoupper(Str::random(12));

        return [
            'gateway_order_id' => $gatewayOrderId,
            'checkout_url' => "https://mercury.phonepe.com/transact/{$gatewayOrderId}",
            'raw' => [
                'merchantTransactionId' => $gatewayOrderId,
                'amount' => $order->amount_paise,
                'code' => 'PAYMENT_INITIATED',
            ],
        ];
    }

    public function verifyWebhookSignature(string $rawBody, array $headers, array $payload): bool
    {
        $xVerify = $headers['x-verify'] ?? '';
        $base64Response = (string) ($payload['response'] ?? '');
        $saltKey = (string) config('payflow.payments.phonepe.salt_key');
        $saltIndex = (string) config('payflow.payments.phonepe.salt_index', '1');

        if ($xVerify === '' || $base64Response === '' || $saltKey === '') {
            return false;
        }

        $expected = hash('sha256', $base64Response . '/pg/v1/pay' . $saltKey) . '###' . $saltIndex;

        return hash_equals($expected, $xVerify);
    }

    public function parseWebhook(array $payload): array
    {
        $decoded = json_decode(base64_decode((string) ($payload['response'] ?? '')) ?: '{}', true) ?: [];
        $data = $decoded['data'] ?? [];
        $code = (string) ($decoded['code'] ?? 'PAYMENT_UNKNOWN');

        $status = match ($code) {
            'PAYMENT_SUCCESS' => 'captured',
            'PAYMENT_ERROR', 'PAYMENT_DECLINED' => 'failed',
            default => 'initiated',
        };

        return [
            'event_id' => (string) ($payload['event_id'] ?? ($data['transactionId'] ?? Str::uuid()->toString())),
            'event_type' => $code,
            'gateway_order_id' => $data['merchantTransactionId'] ?? null,
            'gateway_payment_id' => $data['transactionId'] ?? null,
            'status' => $status,
        ];
    }
}
