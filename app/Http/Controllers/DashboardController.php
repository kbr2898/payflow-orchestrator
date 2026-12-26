<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Shipment;
use App\Models\WebhookEvent;
use App\Services\WebhookProcessor;
use Illuminate\Http\RedirectResponse;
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

        $gatewayBreakdown = PaymentTransaction::selectRaw('gateway, status, COUNT(*) as count, SUM(amount_paise) as total_paise')
            ->groupBy('gateway', 'status')
            ->get();

        $orders = Order::with(['merchant', 'transactions', 'shipment'])
            ->latest()
            ->limit(15)
            ->get();

        $webhooks = WebhookEvent::with('order')
            ->latest()
            ->limit(20)
            ->get();

        return view('dashboard', compact('stats', 'gatewayBreakdown', 'orders', 'webhooks'));
    }

    public function replayWebhook(WebhookEvent $webhookEvent, WebhookProcessor $processor): RedirectResponse
    {
        $result = $processor->replayPaymentWebhook($webhookEvent);

        return back()->with('status', "Webhook #{$webhookEvent->id} replay result: {$result['status']}");
    }
}
