<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(private readonly PaymentGatewayManager $gateways) {}

    public function store(Request $request): JsonResponse
    {
        $idempotencyKey = $request->header('Idempotency-Key');
        if (! $idempotencyKey) {
            return response()->json(['error' => 'Idempotency-Key header is required.'], 422);
        }

        $validated = $request->validate([
            'merchant_code' => ['required', 'string', 'exists:merchants,code'],
            'gateway' => ['required', 'string', Rule::in($this->gateways->supported())],
            'amount_paise' => ['required', 'integer', 'min:100'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email'],
            'customer_phone' => ['nullable', 'string', 'max:20'],
            'shipping_address' => ['required', 'array'],
            'shipping_address.line1' => ['required', 'string'],
            'shipping_address.city' => ['required', 'string'],
            'shipping_address.pincode' => ['required', 'string'],
        ]);

        // Idempotent replay: return existing order + latest transaction
        $existing = Order::with(['transactions', 'shipment'])
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing) {
            return response()->json([
                'idempotent_replay' => true,
                'order' => $existing,
            ], 200);
        }

        $merchant = Merchant::where('code', $validated['merchant_code'])->where('is_active', true)->firstOrFail();

        $result = DB::transaction(function () use ($validated, $merchant, $idempotencyKey) {
            $order = Order::create([
                'merchant_id' => $merchant->id,
                'order_number' => 'ORD-' . strtoupper(Str::random(10)),
                'idempotency_key' => $idempotencyKey,
                'customer_name' => $validated['customer_name'],
                'customer_email' => $validated['customer_email'],
                'customer_phone' => $validated['customer_phone'] ?? null,
                'shipping_address' => $validated['shipping_address'],
                'amount_paise' => $validated['amount_paise'],
                'currency' => strtoupper($validated['currency'] ?? 'INR'),
                'status' => 'pending',
            ]);

            $driver = $this->gateways->driver($validated['gateway']);
            $gatewayOrder = $driver->createPaymentOrder($order);

            $tx = PaymentTransaction::create([
                'order_id' => $order->id,
                'gateway' => $driver->gatewayName(),
                'gateway_order_id' => $gatewayOrder['gateway_order_id'],
                'amount_paise' => $order->amount_paise,
                'status' => 'initiated',
                'raw_response' => $gatewayOrder['raw'],
            ]);

            return [
                'order' => $order->load('transactions'),
                'checkout_url' => $gatewayOrder['checkout_url'],
                'transaction' => $tx,
            ];
        });

        return response()->json([
            'idempotent_replay' => false,
            'order' => $result['order'],
            'checkout_url' => $result['checkout_url'],
        ], 201);
    }

    public function show(string $orderNumber): JsonResponse
    {
        $order = Order::with(['merchant', 'transactions', 'shipment', 'webhookEvents'])
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        return response()->json($order);
    }
}
