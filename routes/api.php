<?php

use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ShipmentController;
use App\Http\Controllers\Api\WebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/orders', [OrderController::class, 'store']);
    Route::get('/orders/{orderNumber}', [OrderController::class, 'show']);
    Route::post('/orders/{orderNumber}/shipments', [ShipmentController::class, 'store']);

    Route::post('/webhooks/payments/{gateway}', [WebhookController::class, 'handlePayment']);
    Route::post('/webhooks/shipping/{provider}', [WebhookController::class, 'handleShipping']);
    Route::post('/webhooks/{webhookEvent}/replay', [WebhookController::class, 'replay']);
});
