<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WebhookEvent;
use App\Services\WebhookProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function __construct(private readonly WebhookProcessor $processor) {}

    public function handlePayment(Request $request, string $gateway): JsonResponse
    {
        $result = $this->processor->processPaymentWebhook(
            $gateway,
            $request->getContent(),
            $request->headers->all(),
            $request->all(),
        );

        return response()->json([
            'status' => $result['status'],
            'event_id' => $result['event']->id,
        ], $result['http_status']);
    }

    public function handleShipping(Request $request, string $provider): JsonResponse
    {
        $result = $this->processor->processShippingWebhook(
            $provider,
            $request->getContent(),
            $request->headers->all(),
            $request->all(),
        );

        return response()->json([
            'status' => $result['status'],
            'event_id' => $result['event']->id,
        ], $result['http_status']);
    }

    public function replay(WebhookEvent $webhookEvent): JsonResponse
    {
        $result = $this->processor->replayPaymentWebhook($webhookEvent);

        return response()->json([
            'status' => $result['status'],
            'event' => $result['event'],
        ], $result['http_status']);
    }
}
