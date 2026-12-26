<?php

namespace Database\Seeders;

use App\Models\Merchant;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Shipment;
use App\Models\WebhookEvent;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $merchant = Merchant::updateOrCreate(
            ['code' => 'MERCH-DEMO-01'],
            [
                'name' => 'Payism Demo Store',
                'email' => 'merchant@example.com',
                'api_key' => 'pf_live_demo_merchant_key',
                'is_active' => true,
            ]
        );

        if (Order::count() > 0) {
            return;
        }

        // 1. Delivered Razorpay + Shiprocket order
        $o1 = Order::create([
            'merchant_id' => $merchant->id,
            'order_number' => 'ORD-RZP1001',
            'idempotency_key' => 'seed-idem-1001',
            'customer_name' => 'Ananya Rao',
            'customer_email' => 'ananya@example.com',
            'customer_phone' => '+91 9845012345',
            'shipping_address' => ['line1' => '12 MG Road', 'city' => 'Bengaluru', 'pincode' => '560001'],
            'amount_paise' => 249900,
            'currency' => 'INR',
            'status' => 'delivered',
        ]);
        PaymentTransaction::create([
            'order_id' => $o1->id,
            'gateway' => 'razorpay',
            'gateway_order_id' => 'order_RzpSeed1001',
            'gateway_payment_id' => 'pay_RzpSeed1001',
            'amount_paise' => 249900,
            'status' => 'captured',
            'signature_verified' => true,
        ]);
        Shipment::create([
            'order_id' => $o1->id,
            'provider' => 'shiprocket',
            'awb_number' => 'SR1001BLR99',
            'courier_name' => 'Delhivery Surface',
            'status' => 'delivered',
            'tracking_events' => [
                ['status' => 'created', 'location' => 'Hyderabad Warehouse', 'timestamp' => now()->subDays(2)->toIso8601String()],
                ['status' => 'in_transit', 'location' => 'Bengaluru Hub', 'timestamp' => now()->subDay()->toIso8601String()],
                ['status' => 'delivered', 'location' => 'Bengaluru', 'timestamp' => now()->subHours(3)->toIso8601String()],
            ],
            'shipped_at' => now()->subDays(2),
            'delivered_at' => now()->subHours(3),
        ]);
        WebhookEvent::create([
            'direction' => 'payment',
            'provider' => 'razorpay',
            'event_id' => 'evt_seed_rzp_1001',
            'event_type' => 'payment.captured',
            'order_id' => $o1->id,
            'signature_valid' => true,
            'status' => 'processed',
            'headers' => ['x-razorpay-signature' => 'verified_hmac_sha256'],
            'payload' => ['event' => 'payment.captured', 'order_id' => 'order_RzpSeed1001', 'amount' => 249900],
            'processed_at' => now()->subDays(2),
        ]);

        // 2. Shipped Cashfree + Ekart order
        $o2 = Order::create([
            'merchant_id' => $merchant->id,
            'order_number' => 'ORD-CF1002',
            'idempotency_key' => 'seed-idem-1002',
            'customer_name' => 'Karthik Reddy',
            'customer_email' => 'karthik@example.com',
            'customer_phone' => '+91 9740098765',
            'shipping_address' => ['line1' => '42 Jubilee Hills', 'city' => 'Hyderabad', 'pincode' => '500033'],
            'amount_paise' => 179900,
            'currency' => 'INR',
            'status' => 'shipped',
        ]);
        PaymentTransaction::create([
            'order_id' => $o2->id,
            'gateway' => 'cashfree',
            'gateway_order_id' => 'cf_ord_Seed1002',
            'gateway_payment_id' => '99881122',
            'amount_paise' => 179900,
            'status' => 'captured',
            'signature_verified' => true,
        ]);
        Shipment::create([
            'order_id' => $o2->id,
            'provider' => 'ekart',
            'awb_number' => 'EK2002HYD88',
            'courier_name' => 'Ekart Logistics',
            'status' => 'in_transit',
            'tracking_events' => [
                ['status' => 'created', 'location' => 'Merchant Warehouse', 'timestamp' => now()->subDay()->toIso8601String()],
                ['status' => 'in_transit', 'location' => 'Hyderabad Hub', 'timestamp' => now()->subHours(5)->toIso8601String()],
            ],
            'shipped_at' => now()->subHours(12),
        ]);
        WebhookEvent::create([
            'direction' => 'payment',
            'provider' => 'cashfree',
            'event_id' => 'evt_seed_cf_1002',
            'event_type' => 'PAYMENT_SUCCESS_WEBHOOK',
            'order_id' => $o2->id,
            'signature_valid' => true,
            'status' => 'processed',
            'headers' => ['x-webhook-signature' => 'verified_base64_hmac'],
            'payload' => ['type' => 'PAYMENT_SUCCESS_WEBHOOK', 'cf_order_id' => 'cf_ord_Seed1002'],
            'processed_at' => now()->subDay(),
        ]);

        // 3. Paid PhonePe order awaiting shipment dispatch
        $o3 = Order::create([
            'merchant_id' => $merchant->id,
            'order_number' => 'ORD-PP1003',
            'idempotency_key' => 'seed-idem-1003',
            'customer_name' => 'Priya Sharma',
            'customer_email' => 'priya@example.com',
            'customer_phone' => '+91 9900112233',
            'shipping_address' => ['line1' => '88 Indiranagar', 'city' => 'Bengaluru', 'pincode' => '560038'],
            'amount_paise' => 89900,
            'currency' => 'INR',
            'status' => 'paid',
        ]);
        PaymentTransaction::create([
            'order_id' => $o3->id,
            'gateway' => 'phonepe',
            'gateway_order_id' => 'PP_SEED1003',
            'gateway_payment_id' => 'T20261226003',
            'amount_paise' => 89900,
            'status' => 'captured',
            'signature_verified' => true,
        ]);
        WebhookEvent::create([
            'direction' => 'payment',
            'provider' => 'phonepe',
            'event_id' => 'evt_seed_pp_1003',
            'event_type' => 'PAYMENT_SUCCESS',
            'order_id' => $o3->id,
            'signature_valid' => true,
            'status' => 'processed',
            'headers' => ['x-verify' => 'verified_sha256###1'],
            'payload' => ['code' => 'PAYMENT_SUCCESS', 'merchantTransactionId' => 'PP_SEED1003'],
            'processed_at' => now()->subHours(2),
        ]);

        // 4. Pending Zaakpay order + failed webhook ready to test Replay
        $o4 = Order::create([
            'merchant_id' => $merchant->id,
            'order_number' => 'ORD-ZP1004',
            'idempotency_key' => 'seed-idem-1004',
            'customer_name' => 'Vikram Patel',
            'customer_email' => 'vikram@example.com',
            'customer_phone' => '+91 9811223344',
            'shipping_address' => ['line1' => '15 Banjara Hills', 'city' => 'Hyderabad', 'pincode' => '500034'],
            'amount_paise' => 349900,
            'currency' => 'INR',
            'status' => 'pending',
        ]);
        PaymentTransaction::create([
            'order_id' => $o4->id,
            'gateway' => 'zaakpay',
            'gateway_order_id' => 'ZP_SEED1004',
            'amount_paise' => 349900,
            'status' => 'initiated',
            'signature_verified' => false,
        ]);
        WebhookEvent::create([
            'direction' => 'payment',
            'provider' => 'zaakpay',
            'event_id' => 'evt_seed_zp_failed_1004',
            'event_type' => 'zaakpay.response.100',
            'order_id' => $o4->id,
            'signature_valid' => true,
            'status' => 'failed',
            'error_message' => 'Simulated transient DB lock timeout during initial webhook delivery.',
            'headers' => ['x-zaakpay-signature' => 'verified_hmac_sha256'],
            'payload' => [
                'event_id' => 'evt_seed_zp_failed_1004',
                'orderId' => 'ZP_SEED1004',
                'pgTransId' => 'ZP_TX_SEED1004',
                'responseCode' => '100',
            ],
        ]);

        // 5. Rejected tampered webhook example
        WebhookEvent::create([
            'direction' => 'payment',
            'provider' => 'razorpay',
            'event_id' => 'evt_seed_tampered_999',
            'event_type' => 'payment.captured',
            'signature_valid' => false,
            'status' => 'rejected',
            'error_message' => 'Invalid webhook signature.',
            'headers' => ['x-razorpay-signature' => 'invalid_forged_sig'],
            'payload' => ['event' => 'payment.captured', 'note' => 'Tampered signature rejected with HTTP 401'],
        ]);
    }
}
