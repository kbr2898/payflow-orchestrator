<?php

namespace App\Services;

use App\Models\PaymentTransaction;
use App\Models\Shipment;
use App\Models\WebhookEvent;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Shipping\ShippingProviderManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WebhookProcessor
{
    public function __construct(
        private readonly PaymentGatewayManager $paymentGateways,
        private readonly ShippingProviderManager $shippingProviders,
    ) {}

    /**
     * Verify, deduplicate, audit-log, and apply an incoming payment webhook.
     *
     * @return array{http_status: int, status: string, event: WebhookEvent}
     */
    public function processPaymentWebhook(string $gateway, string $rawBody, array $headers, array $payload): array
    {
        $driver = $this->paymentGateways->driver($gateway);
        $normalizedHeaders = $this->normalizeHeaders($headers);
        $signatureValid = $driver->verifyWebhookSignature($rawBody, $normalizedHeaders, $payload);
        $parsed = $driver->parseWebhook($payload);

        if (! $signatureValid) {
            $event = WebhookEvent::create([
                'direction' => 'payment',
                'provider' => $driver->gatewayName(),
                'event_id' => $parsed['event_id'] . '_rej_' . Str::random(6),
                'event_type' => $parsed['event_type'],
                'signature_valid' => false,
                'status' => 'rejected',
                'error_message' => 'Invalid webhook signature.',
                'headers' => $this->redactHeaders($normalizedHeaders),
                'payload' => $payload,
            ]);

            return ['http_status' => 401, 'status' => 'rejected', 'event' => $event];
        }

        $existing = WebhookEvent::where('direction', 'payment')
            ->where('provider', $driver->gatewayName())
            ->where('event_id', $parsed['event_id'])
            ->first();

        if ($existing && $existing->status === 'processed') {
            return ['http_status' => 200, 'status' => 'duplicate_ignored', 'event' => $existing];
        }

        $event = $existing ?? WebhookEvent::create([
            'direction' => 'payment',
            'provider' => $driver->gatewayName(),
            'event_id' => $parsed['event_id'],
            'event_type' => $parsed['event_type'],
            'signature_valid' => true,
            'status' => 'received',
            'headers' => $this->redactHeaders($normalizedHeaders),
            'payload' => $payload,
        ]);

        return $this->applyPaymentEvent($event, $parsed);
    }

    public function replayPaymentWebhook(WebhookEvent $event): array
    {
        if ($event->direction !== 'payment' || ! $event->signature_valid) {
            return ['http_status' => 422, 'status' => 'cannot_replay', 'event' => $event];
        }

        $driver = $this->paymentGateways->driver($event->provider);
        $parsed = $driver->parseWebhook($event->payload);

        return $this->applyPaymentEvent($event, $parsed);
    }

    /**
     * Verify, deduplicate, audit-log, and apply an incoming shipping tracking webhook.
     *
     * @return array{http_status: int, status: string, event: WebhookEvent}
     */
    public function processShippingWebhook(string $provider, string $rawBody, array $headers, array $payload): array
    {
        $driver = $this->shippingProviders->driver($provider);
        $normalizedHeaders = $this->normalizeHeaders($headers);
        $signatureValid = $driver->verifyWebhook($rawBody, $normalizedHeaders);
        $parsed = $driver->parseTrackingWebhook($payload);

        if (! $signatureValid) {
            $event = WebhookEvent::create([
                'direction' => 'shipping',
                'provider' => $driver->providerName(),
                'event_id' => $parsed['event_id'] . '_rej_' . Str::random(6),
                'event_type' => 'tracking.' . $parsed['status'],
                'signature_valid' => false,
                'status' => 'rejected',
                'error_message' => 'Invalid shipping webhook credential.',
                'headers' => $this->redactHeaders($normalizedHeaders),
                'payload' => $payload,
            ]);

            return ['http_status' => 401, 'status' => 'rejected', 'event' => $event];
        }

        $existing = WebhookEvent::where('direction', 'shipping')
            ->where('provider', $driver->providerName())
            ->where('event_id', $parsed['event_id'])
            ->first();

        if ($existing && $existing->status === 'processed') {
            return ['http_status' => 200, 'status' => 'duplicate_ignored', 'event' => $existing];
        }

        $event = $existing ?? WebhookEvent::create([
            'direction' => 'shipping',
            'provider' => $driver->providerName(),
            'event_id' => $parsed['event_id'],
            'event_type' => 'tracking.' . $parsed['status'],
            'signature_valid' => true,
            'status' => 'received',
            'headers' => $this->redactHeaders($normalizedHeaders),
            'payload' => $payload,
        ]);

        return DB::transaction(function () use ($event, $parsed) {
            $shipment = Shipment::where('awb_number', $parsed['awb_number'])
                ->lockForUpdate()
                ->first();

            if (! $shipment) {
                $event->update([
                    'status' => 'failed',
                    'error_message' => "Shipment not found for AWB {$parsed['awb_number']}.",
                ]);

                return ['http_status' => 404, 'status' => 'failed', 'event' => $event->fresh()];
            }

            $history = $shipment->tracking_events ?? [];
            $history[] = [
                'status' => $parsed['status'],
                'location' => $parsed['location'],
                'timestamp' => now()->toIso8601String(),
            ];

            $shipment->update([
                'status' => $parsed['status'],
                'tracking_events' => $history,
                'shipped_at' => $shipment->shipped_at ?? ($parsed['status'] === 'picked_up' ? now() : null),
                'delivered_at' => $parsed['status'] === 'delivered' ? now() : $shipment->delivered_at,
            ]);

            if (in_array($parsed['status'], ['picked_up', 'in_transit', 'out_for_delivery'], true)) {
                $shipment->order()->update(['status' => 'shipped']);
            } elseif ($parsed['status'] === 'delivered') {
                $shipment->order()->update(['status' => 'delivered']);
            }

            $event->update([
                'order_id' => $shipment->order_id,
                'status' => 'processed',
                'error_message' => null,
                'processed_at' => now(),
            ]);

            return ['http_status' => 200, 'status' => 'processed', 'event' => $event->fresh()];
        });
    }

    private function applyPaymentEvent(WebhookEvent $event, array $parsed): array
    {
        return DB::transaction(function () use ($event, $parsed) {
            $tx = PaymentTransaction::where('gateway', $event->provider)
                ->where('gateway_order_id', $parsed['gateway_order_id'])
                ->lockForUpdate()
                ->first();

            if (! $tx) {
                $event->update([
                    'status' => 'failed',
                    'error_message' => "Transaction not found for gateway_order_id={$parsed['gateway_order_id']}.",
                ]);

                return ['http_status' => 404, 'status' => 'failed', 'event' => $event->fresh()];
            }

            $tx->update([
                'gateway_payment_id' => $parsed['gateway_payment_id'] ?? $tx->gateway_payment_id,
                'status' => $parsed['status'],
                'signature_verified' => true,
            ]);

            $order = $tx->order()->lockForUpdate()->first();
            if ($order) {
                $nextOrderStatus = match ($parsed['status']) {
                    'captured' => 'paid',
                    'failed' => $order->status === 'paid' ? 'paid' : 'failed',
                    default => $order->status,
                };
                $order->update(['status' => $nextOrderStatus]);
            }

            $event->update([
                'order_id' => $tx->order_id,
                'status' => 'processed',
                'error_message' => null,
                'processed_at' => now(),
            ]);

            return ['http_status' => 200, 'status' => 'processed', 'event' => $event->fresh()];
        });
    }

    private function normalizeHeaders(array $headers): array
    {
        $out = [];
        foreach ($headers as $k => $v) {
            $out[strtolower((string) $k)] = is_array($v) ? (string) ($v[0] ?? '') : (string) $v;
        }
        return $out;
    }

    private function redactHeaders(array $headers): array
    {
        foreach (['authorization', 'x-api-key'] as $sensitive) {
            if (isset($headers[$sensitive])) {
                $headers[$sensitive] = '[REDACTED]';
            }
        }
        return $headers;
    }
}
