# PayFlow Orchestrator — Multi-Gateway Payment, Webhook & Logistics Engine

A production-oriented **Laravel 12** payment orchestration, webhook reliability, and shipping fulfillment engine built around real-world e-commerce backend architecture:

- **4 Payment Gateways:** **Razorpay**, **Cashfree**, **PhonePe**, and **Zaakpay** (Strategy + Manager pattern)
- **2 Shipping / Logistics Providers:** **Shiprocket** and **Ekart**
- **Idempotency & Concurrency Safety:** `Idempotency-Key` checkout deduplication, `(direction, provider, event_id)` webhook deduplication, and `DB::transaction()` + `lockForUpdate()` state transitions
- **Production Debugging:** Full `webhook_events` audit log with signature verification status, error capture, and **1-click webhook replay** (API + Operations Dashboard)

---

## Architecture

```text
POST /api/v1/orders (Idempotency-Key)
   └── OrderController ──► PaymentGatewayManager (Razorpay | Cashfree | PhonePe | Zaakpay)
                                 │
                                 ▼
POST /api/v1/webhooks/payments/{gateway}
   └── WebhookProcessor
         ├── Verify HMAC / SHA256 X-VERIFY signature (reject 401 if invalid)
         ├── Deduplicate by (direction, provider, event_id)
         ├── DB::transaction + lockForUpdate() ──► Update PaymentTransaction & Order
         └── Audit log in webhook_events (supports POST /api/v1/webhooks/{id}/replay)
                                 │
                                 ▼
POST /api/v1/orders/{order}/shipments (Shiprocket | Ekart)
   └── Dispatch AWB ──► Ingest tracking webhooks ──► fulfilled → shipped → delivered
```

---

## Gateway Signature Verification Specs

| Provider | Verification Header | Algorithm |
| :--- | :--- | :--- |
| **Razorpay** | `X-Razorpay-Signature` | `HMAC-SHA256(rawBody, webhookSecret)` |
| **Cashfree** | `x-webhook-signature` + `x-webhook-timestamp` | `Base64(HMAC-SHA256(timestamp + rawBody, webhookSecret))` |
| **PhonePe** | `X-VERIFY` | `SHA256(base64Response + "/pg/v1/pay" + saltKey) + "###" + saltIndex` |
| **Zaakpay** | `X-Zaakpay-Signature` | `HMAC-SHA256(rawBody, secretKey)` |
| **Shiprocket** | `x-api-key` | Constant-time token comparison (`hash_equals`) |
| **Ekart** | `X-Ekart-Signature` | `HMAC-SHA256(rawBody, ekartSecret)` |

---

## API Endpoints

| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `POST` | `/api/v1/orders` | Create idempotent order & initiate gateway payment |
| `GET` | `/api/v1/orders/{orderNumber}` | Fetch order, transactions, shipment & webhook audit trail |
| `POST` | `/api/v1/orders/{orderNumber}/shipments` | Dispatch shipment via `shiprocket` or `ekart` (paid orders only) |
| `POST` | `/api/v1/webhooks/payments/{gateway}` | Verify & process payment gateway webhook |
| `POST` | `/api/v1/webhooks/shipping/{provider}` | Verify & process shipping tracking webhook |
| `POST` | `/api/v1/webhooks/{webhookEvent}/replay` | Replay a failed verified webhook event |
| `GET` | `/` | Live Operations & Webhook Debugging Dashboard |

---

## Getting Started

```bash
git clone https://github.com/kbr2898/payflow-orchestrator.git
cd payflow-orchestrator
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Run the full test suite:

```bash
php artisan test
```

## License

This project is licensed under the [MIT License](LICENSE).
