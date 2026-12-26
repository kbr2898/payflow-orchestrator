<?php

namespace Tests\Feature;

use App\Models\Merchant;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayflowOrchestratorTest extends TestCase
{
    use RefreshDatabase;

    private Merchant $merchant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->merchant = Merchant::create([
            'name' => 'Payism Demo Merchant',
            'code' => 'MERCH-01',
            'email' => 'merchant@example.com',
            'api_key' => 'test_merchant_key',
            'is_active' => true,
        ]);
    }

    public function test_order_creation_is_idempotent_by_idempotency_key(): void
    {
        $payload = [
            'merchant_code' => 'MERCH-01',
            'gateway' => 'razorpay',
            'amount_paise' => 149900,
            'customer_name' => 'Ananya Rao',
            'customer_email' => 'ananya@example.com',
            'shipping_address' => [
                'line1' => '12 MG Road',
                'city' => 'Bengaluru',
                'pincode' => '560001',
            ],
        ];

        $first = $this->withHeaders(['Idempotency-Key' => 'idem-checkout-001'])
            ->postJson('/api/v1/orders', $payload)
            ->assertCreated()
            ->assertJsonPath('idempotent_replay', false);

        $second = $this->withHeaders(['Idempotency-Key' => 'idem-checkout-001'])
            ->postJson('/api/v1/orders', $payload)
            ->assertOk()
            ->assertJsonPath('idempotent_replay', true);

        $this->assertSame($first->json('order.order_number'), $second->json('order.order_number'));
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payment_transactions', 1);
    }

    public function test_razorpay_cashfree_phonepe_and_zaakpay_webhooks_verify_and_capture(): void
    {
        // 1. Razorpay
        $rzpOrder = $this->createOrder('razorpay', 'idem-rzp-1');
        $rzpGwOrderId = $rzpOrder['transactions'][0]['gateway_order_id'];
        $rzpBody = json_encode([
            'event_id' => 'evt_rzp_1',
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => ['id' => 'pay_rzp_1', 'order_id' => $rzpGwOrderId]]],
        ]);
        $rzpSig = hash_hmac('sha256', $rzpBody, config('payflow.payments.razorpay.webhook_secret'));

        $this->call('POST', '/api/v1/webhooks/payments/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $rzpSig,
        ], $rzpBody)->assertOk()->assertJsonPath('status', 'processed');

        // Duplicate Razorpay webhook is safely ignored
        $this->call('POST', '/api/v1/webhooks/payments/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $rzpSig,
        ], $rzpBody)->assertOk()->assertJsonPath('status', 'duplicate_ignored');

        // 2. Cashfree
        $cfOrder = $this->createOrder('cashfree', 'idem-cf-1');
        $cfGwOrderId = $cfOrder['transactions'][0]['gateway_order_id'];
        $cfBody = json_encode([
            'event_id' => 'evt_cf_1',
            'type' => 'PAYMENT_SUCCESS_WEBHOOK',
            'data' => [
                'order' => ['cf_order_id' => $cfGwOrderId],
                'payment' => ['cf_payment_id' => '99887766'],
            ],
        ]);
        $ts = '1735200000';
        $cfSig = base64_encode(hash_hmac('sha256', $ts . $cfBody, config('payflow.payments.cashfree.webhook_secret'), true));

        $this->call('POST', '/api/v1/webhooks/payments/cashfree', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
            'HTTP_X_WEBHOOK_SIGNATURE' => $cfSig,
        ], $cfBody)->assertOk()->assertJsonPath('status', 'processed');

        // 3. PhonePe
        $ppOrder = $this->createOrder('phonepe', 'idem-pp-1');
        $ppGwOrderId = $ppOrder['transactions'][0]['gateway_order_id'];
        $encoded = base64_encode(json_encode([
            'code' => 'PAYMENT_SUCCESS',
            'data' => ['merchantTransactionId' => $ppGwOrderId, 'transactionId' => 'T20261226'],
        ]));
        $ppBody = json_encode(['event_id' => 'evt_pp_1', 'response' => $encoded]);
        $xVerify = hash('sha256', $encoded . '/pg/v1/pay' . config('payflow.payments.phonepe.salt_key'))
            . '###' . config('payflow.payments.phonepe.salt_index');

        $this->call('POST', '/api/v1/webhooks/payments/phonepe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_VERIFY' => $xVerify,
        ], $ppBody)->assertOk()->assertJsonPath('status', 'processed');

        // 4. Zaakpay
        $zpOrder = $this->createOrder('zaakpay', 'idem-zp-1');
        $zpGwOrderId = $zpOrder['transactions'][0]['gateway_order_id'];
        $zpBody = json_encode([
            'event_id' => 'evt_zp_1',
            'orderId' => $zpGwOrderId,
            'pgTransId' => 'ZP_TX_999',
            'responseCode' => '100',
        ]);
        $zpSig = hash_hmac('sha256', $zpBody, config('payflow.payments.zaakpay.secret_key'));

        $this->call('POST', '/api/v1/webhooks/payments/zaakpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_ZAAKPAY_SIGNATURE' => $zpSig,
        ], $zpBody)->assertOk()->assertJsonPath('status', 'processed');

        $this->assertSame(4, Order::where('status', 'paid')->count());
    }

    public function test_invalid_webhook_signature_is_rejected_and_logged(): void
    {
        $body = json_encode(['event_id' => 'evt_bad_1', 'event' => 'payment.captured']);

        $this->call('POST', '/api/v1/webhooks/payments/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => 'tampered-signature',
        ], $body)->assertUnauthorized()->assertJsonPath('status', 'rejected');

        $this->assertDatabaseHas('webhook_events', [
            'provider' => 'razorpay',
            'signature_valid' => false,
            'status' => 'rejected',
        ]);
    }

    public function test_failed_webhook_can_be_replayed_after_transaction_exists(): void
    {
        $body = json_encode([
            'event_id' => 'evt_race_1',
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => ['id' => 'pay_race_1', 'order_id' => 'order_late_123']]],
        ]);
        $sig = hash_hmac('sha256', $body, config('payflow.payments.razorpay.webhook_secret'));

        $res = $this->call('POST', '/api/v1/webhooks/payments/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $sig,
        ], $body)->assertNotFound()->assertJsonPath('status', 'failed');

        $order = Order::create([
            'merchant_id' => $this->merchant->id,
            'order_number' => 'ORD-RACE001',
            'idempotency_key' => 'idem-race-1',
            'customer_name' => 'Late Commit',
            'customer_email' => 'late@example.com',
            'shipping_address' => ['line1' => '1 Main', 'city' => 'Hyd', 'pincode' => '500001'],
            'amount_paise' => 50000,
            'currency' => 'INR',
            'status' => 'pending',
        ]);

        PaymentTransaction::create([
            'order_id' => $order->id,
            'gateway' => 'razorpay',
            'gateway_order_id' => 'order_late_123',
            'amount_paise' => 50000,
            'status' => 'initiated',
        ]);

        $eventId = $res->json('event_id');
        $this->postJson("/api/v1/webhooks/{$eventId}/replay")
            ->assertOk()
            ->assertJsonPath('status', 'processed');

        $this->assertSame('paid', $order->fresh()->status);
    }

    public function test_shiprocket_and_ekart_fulfillment_and_tracking_webhooks(): void
    {
        $unpaid = $this->createOrder('razorpay', 'idem-unpaid-1');
        $this->postJson("/api/v1/orders/{$unpaid['order_number']}/shipments", ['provider' => 'shiprocket'])
            ->assertUnprocessable();

        $order = Order::where('order_number', $unpaid['order_number'])->firstOrFail();
        $order->update(['status' => 'paid']);

        $shipRes = $this->postJson("/api/v1/orders/{$order->order_number}/shipments", ['provider' => 'ekart'])
            ->assertCreated();

        $awb = $shipRes->json('awb_number');
        $this->assertSame('fulfilled', $order->fresh()->status);

        $ekartBody = json_encode([
            'event_id' => 'ek_evt_1',
            'tracking_id' => $awb,
            'status' => 'delivered',
            'hub' => 'Hyderabad Hub',
        ]);
        $ekartSig = hash_hmac('sha256', $ekartBody, config('payflow.shipping.ekart.secret'));

        $this->call('POST', '/api/v1/webhooks/shipping/ekart', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_EKART_SIGNATURE' => $ekartSig,
        ], $ekartBody)->assertOk()->assertJsonPath('status', 'processed');

        $this->assertSame('delivered', $order->fresh()->status);
        $this->get('/')->assertOk()->assertSee('PayFlow Orchestrator');
    }

    private function createOrder(string $gateway, string $idempotencyKey): array
    {
        return $this->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->postJson('/api/v1/orders', [
                'merchant_code' => 'MERCH-01',
                'gateway' => $gateway,
                'amount_paise' => 99900,
                'customer_name' => 'Test Buyer',
                'customer_email' => 'buyer@example.com',
                'shipping_address' => [
                    'line1' => '42 Residency Rd',
                    'city' => 'Hyderabad',
                    'pincode' => '500081',
                ],
            ])
            ->assertCreated()
            ->json('order');
    }
}
