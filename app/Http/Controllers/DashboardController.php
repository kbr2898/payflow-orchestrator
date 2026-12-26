<?php

namespace App\Http\Controllers;

use App\Models\Merchant;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Shipment;
use App\Models\WebhookEvent;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Shipping\ShippingProviderManager;
use App\Services\WebhookProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $stats = [
            'total_orders' => Order::count(),
            'paid_volume_inr' => Order::whereIn('status', ['paid', 'fulfilled', 'shipped', 'delivered'])->sum('amount_paise') / 100,
            'active_shipments' => Shipment::whereIn('status', ['created', 'picked_up', 'in_transit', 'out_for_delivery'])->count(),
            'failed_webhooks' => WebhookEvent::whereIn('status', ['failed', 'rejected'])->count(),
        ];

        $gatewayBreakdown = PaymentTransaction::selectRaw('gateway, COUNT(*) as tx_count, SUM(amount_paise) as total_paise')
            ->groupBy('gateway')
            ->get();

        $orders = Order::with(['merchant', 'transactions', 'shipment'])
            ->latest()
            ->limit(20)
            ->get();

        $webhooks = WebhookEvent::with('order')
            ->latest()
            ->limit(25)
            ->get();

        return view('dashboard', compact('stats', 'gatewayBreakdown', 'orders', 'webhooks'));
    }

    public function createOrder(Request $request, PaymentGatewayManager $gateways): RedirectResponse
    {
        $validated = $request->validate([
            'gateway' => ['required', 'string', Rule::in($gateways->supported())],
            'amount_inr' => ['required', 'numeric', 'min:1'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email'],
            'city' => ['required', 'string', 'max:100'],
        ]);

        $merchant = Merchant::firstOrCreate(
            ['code' => 'MERCH-DEMO-01'],
            ['name' => 'Payism Demo Store', 'email' => 'merchant@example.com', 'api_key' => 'pf_live_demo_merchant_key', 'is_active' => true]
        );

        $order = DB::transaction(function () use ($validated, $merchant, $gateways) {
            $amountPaise = (int) round($validated['amount_inr'] * 100);
            $order = Order::create([
                'merchant_id' => $merchant->id,
                'order_number' => 'ORD-' . strtoupper(Str::random(8)),
                'idempotency_key' => 'ui-' . Str::uuid()->toString(),
                'customer_name' => $validated['customer_name'],
                'customer_email' => $validated['customer_email'],
                'shipping_address' => ['line1' => 'Demo Street', 'city' => $validated['city'], 'pincode' => '500001'],
                'amount_paise' => $amountPaise,
                'currency' => 'INR',
                'status' => 'pending',
            ]);

            $driver = $gateways->driver($validated['gateway']);
            $gw = $driver->createPaymentOrder($order);

            PaymentTransaction::create([
                'order_id' => $order->id,
                'gateway' => $driver->gatewayName(),
                'gateway_order_id' => $gw['gateway_order_id'],
                'amount_paise' => $amountPaise,
                'status' => 'initiated',
                'raw_response' => $gw['raw'],
            ]);

            return $order;
        });

        return back()->with('status', "Created order {$order->order_number} via " . strtoupper($validated['gateway']) . '.');
    }

    public function simulatePaymentWebhook(Request $request, Order $order, WebhookProcessor $processor): RedirectResponse
    {
        $tx = $order->transactions()->latest()->firstOrFail();
        $mode = $request->input('mode', 'success');
        $eventId = 'evt_sim_' . Str::random(8);

        [$payload, $headers] = match ($tx->gateway) {
            'razorpay' => [
                ['event_id' => $eventId, 'event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_' . Str::random(10), 'order_id' => $tx->gateway_order_id]]]],
                [],
            ],
            'cashfree' => [
                ['event_id' => $eventId, 'type' => 'PAYMENT_SUCCESS_WEBHOOK', 'data' => ['order' => ['cf_order_id' => $tx->gateway_order_id], 'payment' => ['cf_payment_id' => (string) random_int(100000, 999999)]]],
                ['x-webhook-timestamp' => (string) time()],
            ],
            'phonepe' => [
                ['event_id' => $eventId, 'response' => base64_encode(json_encode(['code' => 'PAYMENT_SUCCESS', 'data' => ['merchantTransactionId' => $tx->gateway_order_id, 'transactionId' => 'T' . random_int(100000, 999999)]]))],
                [],
            ],
            'zaakpay' => [
                ['event_id' => $eventId, 'orderId' => $tx->gateway_order_id, 'pgTransId' => 'ZP_' . Str::random(8), 'responseCode' => '100'],
                [],
            ],
        };

        $raw = json_encode($payload);
        if ($mode === 'invalid') {
            $headers['x-razorpay-signature'] = 'tampered_sig';
            $headers['x-webhook-signature'] = 'tampered_sig';
            $headers['x-verify'] = 'tampered_sig';
            $headers['x-zaakpay-signature'] = 'tampered_sig';
        } else {
            if ($tx->gateway === 'razorpay') {
                $headers['x-razorpay-signature'] = hash_hmac('sha256', $raw, config('payflow.payments.razorpay.webhook_secret'));
            } elseif ($tx->gateway === 'cashfree') {
                $headers['x-webhook-signature'] = base64_encode(hash_hmac('sha256', $headers['x-webhook-timestamp'] . $raw, config('payflow.payments.cashfree.webhook_secret'), true));
            } elseif ($tx->gateway === 'phonepe') {
                $headers['x-verify'] = hash('sha256', $payload['response'] . '/pg/v1/pay' . config('payflow.payments.phonepe.salt_key')) . '###' . config('payflow.payments.phonepe.salt_index');
            } elseif ($tx->gateway === 'zaakpay') {
                $headers['x-zaakpay-signature'] = hash_hmac('sha256', $raw, config('payflow.payments.zaakpay.secret_key'));
            }
        }

        $res = $processor->processPaymentWebhook($tx->gateway, $raw, $headers, $payload);

        return back()->with('status', "Simulated {$tx->gateway} webhook for {$order->order_number}: {$res['status']}");
    }

    public function dispatchShipment(Request $request, Order $order, ShippingProviderManager $providers): RedirectResponse
    {
        $provider = $request->validate(['provider' => ['required', Rule::in($providers->supported())]])['provider'];
        $driver = $providers->driver($provider);
        $res = $driver->createShipment($order);

        Shipment::create([
            'order_id' => $order->id,
            'provider' => $driver->providerName(),
            'awb_number' => $res['awb_number'],
            'courier_name' => $res['courier_name'],
            'status' => $res['status'],
            'tracking_events' => [['status' => 'created', 'location' => 'Merchant Warehouse', 'timestamp' => now()->toIso8601String()]],
        ]);
        $order->update(['status' => 'fulfilled']);

        return back()->with('status', "Dispatched {$provider} shipment ({$res['awb_number']}) for {$order->order_number}.");
    }

    public function simulateDelivery(Order $order, WebhookProcessor $processor): RedirectResponse
    {
        $shipment = $order->shipment;
        if (! $shipment) {
            return back()->with('status', 'No shipment found.');
        }

        $eventId = 'ship_sim_' . Str::random(8);
        if ($shipment->provider === 'shiprocket') {
            $payload = ['event_id' => $eventId, 'awb' => $shipment->awb_number, 'current_status' => 'DELIVERED', 'location' => 'Customer Address'];
            $raw = json_encode($payload);
            $headers = ['x-api-key' => config('payflow.shipping.shiprocket.token')];
        } else {
            $payload = ['event_id' => $eventId, 'tracking_id' => $shipment->awb_number, 'status' => 'delivered', 'hub' => 'Destination Hub'];
            $raw = json_encode($payload);
            $headers = ['x-ekart-signature' => hash_hmac('sha256', $raw, config('payflow.shipping.ekart.secret'))];
        }

        $res = $processor->processShippingWebhook($shipment->provider, $raw, $headers, $payload);

        return back()->with('status', "Simulated {$shipment->provider} delivery webhook for {$order->order_number}: {$res['status']}");
    }

    public function replayWebhook(WebhookEvent $webhookEvent, WebhookProcessor $processor): RedirectResponse
    {
        $result = $processor->replayPaymentWebhook($webhookEvent);

        return back()->with('status', "Webhook #{$webhookEvent->id} replay result: {$result['status']}");
    }
}
