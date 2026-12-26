<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\Shipping\ShippingProviderManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ShipmentController extends Controller
{
    public function __construct(private readonly ShippingProviderManager $providers) {}

    public function store(Request $request, string $orderNumber): JsonResponse
    {
        $validated = $request->validate([
            'provider' => ['required', 'string', Rule::in($this->providers->supported())],
        ]);

        return DB::transaction(function () use ($validated, $orderNumber) {
            $order = Order::where('order_number', $orderNumber)->lockForUpdate()->firstOrFail();

            if (! in_array($order->status, ['paid', 'fulfilled'], true)) {
                return response()->json([
                    'error' => "Cannot dispatch shipment while order status is '{$order->status}'. Payment must be captured first.",
                ], 422);
            }

            $driver = $this->providers->driver($validated['provider']);
            $res = $driver->createShipment($order);

            $shipment = Shipment::create([
                'order_id' => $order->id,
                'provider' => $driver->providerName(),
                'awb_number' => $res['awb_number'],
                'courier_name' => $res['courier_name'],
                'status' => $res['status'],
                'tracking_events' => [[
                    'status' => 'created',
                    'location' => 'Merchant Warehouse',
                    'timestamp' => now()->toIso8601String(),
                ]],
            ]);

            $order->update(['status' => 'fulfilled']);

            return response()->json($shipment, 201);
        });
    }
}
