<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PayFlow Orchestrator — Payment, Webhook & Logistics Console</title>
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
        <div class="alert alert-info alert-dismissible fade show" role="alert">
            {{ session('status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <!-- KPI Cards -->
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

    <!-- Interactive Checkout Simulator + Gateway Summary -->
    <div class="row g-3 mb-4">
        <div class="col-lg-8">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-semibold">Create Checkout Order (Interactive Simulator)</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('ui.orders.create') }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-3">
                            <label class="form-label small text-muted mb-1">Gateway</label>
                            <select name="gateway" class="form-select form-select-sm" required>
                                <option value="razorpay">Razorpay</option>
                                <option value="cashfree">Cashfree</option>
                                <option value="phonepe">PhonePe</option>
                                <option value="zaakpay">Zaakpay</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small text-muted mb-1">Amount (&#8377;)</label>
                            <input type="number" name="amount_inr" class="form-control form-control-sm" value="1499" min="1" step="0.01" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small text-muted mb-1">Customer Name</label>
                            <input type="text" name="customer_name" class="form-control form-control-sm" value="Rohan Verma" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small text-muted mb-1">City</label>
                            <input type="text" name="city" class="form-control form-control-sm" value="Hyderabad" required>
                        </div>
                        <div class="col-md-2 d-grid">
                            <button class="btn btn-sm btn-primary">Create Order</button>
                        </div>
                        <input type="hidden" name="customer_email" value="rohan@example.com">
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-semibold">Gateway Volume</div>
                <div class="card-body py-2">
                    @forelse($gatewayBreakdown as $gw)
                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom small">
                            <span class="badge bg-secondary text-uppercase">{{ $gw->gateway }}</span>
                            <span>{{ $gw->tx_count }} tx · <strong>&#8377;{{ number_format($gw->total_paise / 100, 2) }}</strong></span>
                        </div>
                    @empty
                        <div class="text-muted small py-2">No transactions yet.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- Orders & Fulfillment Table -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white fw-semibold">Orders, Payment Simulation &amp; Logistics Fulfillment</div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Order #</th>
                        <th>Customer</th>
                        <th>Gateway</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Shipment / AWB</th>
                        <th>Interactive Actions</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($orders as $order)
                    @php $tx = $order->transactions->last(); @endphp
                    <tr>
                        <td class="fw-semibold">{{ $order->order_number }}</td>
                        <td>{{ $order->customer_name }}<br><small class="text-muted">{{ $order->shipping_address['city'] ?? '' }}</small></td>
                        <td><span class="badge bg-secondary text-uppercase">{{ $tx?->gateway ?? 'n/a' }}</span></td>
                        <td>&#8377;{{ number_format($order->amount_paise / 100, 2) }}</td>
                        <td>
                            @php
                                $badge = match($order->status) {
                                    'delivered' => 'bg-success',
                                    'shipped', 'fulfilled', 'paid' => 'bg-primary',
                                    'failed' => 'bg-danger',
                                    default => 'bg-warning text-dark',
                                };
                            @endphp
                            <span class="badge {{ $badge }}">{{ $order->status }}</span>
                        </td>
                        <td>
                            @if($order->shipment)
                                <span class="small fw-semibold">{{ strtoupper($order->shipment->provider) }}</span> · <code>{{ $order->shipment->awb_number }}</code><br>
                                <span class="badge bg-info text-dark">{{ $order->shipment->status }}</span>
                            @else
                                <span class="text-muted small">Not dispatched</span>
                            @endif
                        </td>
                        <td>
                            <div class="d-flex flex-wrap gap-1">
                                @if($order->status === 'pending' || $order->status === 'failed')
                                    <form method="POST" action="{{ route('ui.orders.simulate-payment', $order) }}">
                                        @csrf
                                        <input type="hidden" name="mode" value="success">
                                        <button class="btn btn-xs btn-sm btn-outline-success py-0 px-2">Simulate Paid</button>
                                    </form>
                                    <form method="POST" action="{{ route('ui.orders.simulate-payment', $order) }}">
                                        @csrf
                                        <input type="hidden" name="mode" value="invalid">
                                        <button class="btn btn-xs btn-sm btn-outline-danger py-0 px-2">Bad Sig</button>
                                    </form>
                                @elseif($order->status === 'paid' && ! $order->shipment)
                                    <form method="POST" action="{{ route('ui.orders.dispatch-shipment', $order) }}" class="d-flex gap-1">
                                        @csrf
                                        <select name="provider" class="form-select form-select-sm py-0" style="width:auto;">
                                            <option value="shiprocket">Shiprocket</option>
                                            <option value="ekart">Ekart</option>
                                        </select>
                                        <button class="btn btn-sm btn-outline-primary py-0 px-2">Ship</button>
                                    </form>
                                @elseif($order->shipment && $order->shipment->status !== 'delivered')
                                    <form method="POST" action="{{ route('ui.orders.simulate-delivery', $order) }}">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-success py-0 px-2">Mark Delivered</button>
                                    </form>
                                @else
                                    <span class="text-muted small">Completed</span>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No orders yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Webhook Audit Log -->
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
                        <td>
                            <code>{{ $event->event_type }}</code>
                            @if($event->error_message)
                                <div class="text-danger small">{{ $event->error_message }}</div>
                            @endif
                        </td>
                        <td>
                            @if($event->signature_valid)
                                <span class="badge bg-success">Verified</span>
                            @else
                                <span class="badge bg-danger">Invalid</span>
                            @endif
                        </td>
                        <td><span class="badge bg-secondary">{{ $event->status }}</span></td>
                        <td class="d-flex gap-1">
                            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2"
                                    data-bs-toggle="modal" data-bs-target="#payloadModal{{ $event->id }}">
                                Payload
                            </button>
                            @if($event->direction === 'payment' && $event->signature_valid && $event->status === 'failed')
                                <form method="POST" action="{{ route('webhooks.replay', $event) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-primary py-0 px-2">Replay</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                    <div class="modal fade" id="payloadModal{{ $event->id }}" tabindex="-1">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h6 class="modal-title">Webhook #{{ $event->id }} ({{ $event->provider }} · {{ $event->event_type }})</h6>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="small text-muted mb-1">Headers</div>
                                    <pre class="bg-light p-2 rounded small">{{ json_encode($event->headers, JSON_PRETTY_PRINT) }}</pre>
                                    <div class="small text-muted mb-1">Payload</div>
                                    <pre class="bg-light p-2 rounded small mb-0">{{ json_encode($event->payload, JSON_PRETTY_PRINT) }}</pre>
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No webhook events recorded yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
