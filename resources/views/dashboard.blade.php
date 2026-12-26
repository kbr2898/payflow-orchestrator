<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PayFlow Orchestrator — Operations & Webhook Debugger</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark mb-4">
    <div class="container">
        <span class="navbar-brand fw-semibold">PayFlow Orchestrator</span>
        <span class="text-secondary small">Multi-Gateway Payments (Razorpay · Cashfree · PhonePe · Zaakpay) &amp; Logistics (Shiprocket · Ekart)</span>
    </div>
</nav>

<div class="container pb-5">
    @if(session('status'))
        <div class="alert alert-info">{{ session('status') }}</div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <div class="text-muted small">Total Orders</div>
                    <div class="fs-3 fw-bold">{{ $stats['total_orders'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <div class="text-muted small">Captured Volume</div>
                    <div class="fs-3 fw-bold text-success">&#8377;{{ number_format($stats['paid_volume_inr'], 2) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <div class="text-muted small">Active Shipments</div>
                    <div class="fs-3 fw-bold text-primary">{{ $stats['active_shipments'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <div class="text-muted small">Failed / Rejected Webhooks</div>
                    <div class="fs-3 fw-bold text-danger">{{ $stats['failed_webhooks'] }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white fw-semibold">Recent Orders &amp; Fulfillment</div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Order #</th>
                        <th>Customer</th>
                        <th>Gateway</th>
                        <th>Amount</th>
                        <th>Order Status</th>
                        <th>Shipment / AWB</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($orders as $order)
                    @php $tx = $order->transactions->last(); @endphp
                    <tr>
                        <td class="fw-semibold">{{ $order->order_number }}</td>
                        <td>{{ $order->customer_name }}<br><small class="text-muted">{{ $order->customer_email }}</small></td>
                        <td><span class="badge bg-secondary text-uppercase">{{ $tx?->gateway ?? 'n/a' }}</span></td>
                        <td>&#8377;{{ number_format($order->amount_paise / 100, 2) }}</td>
                        <td><span class="badge bg-primary">{{ $order->status }}</span></td>
                        <td>
                            @if($order->shipment)
                                {{ strtoupper($order->shipment->provider) }} · <code>{{ $order->shipment->awb_number }}</code>
                                <span class="badge bg-info text-dark">{{ $order->shipment->status }}</span>
                            @else
                                <span class="text-muted">Not dispatched</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No orders yet. POST to <code>/api/v1/orders</code> to create one.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-white fw-semibold">Webhook Audit Log &amp; Replay</div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>Direction</th>
                        <th>Provider</th>
                        <th>Event Type</th>
                        <th>Signature</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($webhooks as $event)
                    <tr>
                        <td>#{{ $event->id }}</td>
                        <td>{{ $event->direction }}</td>
                        <td><span class="badge bg-dark text-uppercase">{{ $event->provider }}</span></td>
                        <td><code>{{ $event->event_type }}</code></td>
                        <td>
                            @if($event->signature_valid)
                                <span class="badge bg-success">Verified</span>
                            @else
                                <span class="badge bg-danger">Invalid</span>
                            @endif
                        </td>
                        <td><span class="badge bg-secondary">{{ $event->status }}</span></td>
                        <td>
                            @if($event->direction === 'payment' && $event->signature_valid && $event->status === 'failed')
                                <form method="POST" action="{{ route('webhooks.replay', $event) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-primary">Replay</button>
                                </form>
                            @else
                                <span class="text-muted small">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No webhook events recorded yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>
