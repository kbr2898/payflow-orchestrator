<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::post('/orders', [DashboardController::class, 'createOrder'])->name('ui.orders.create');
Route::post('/orders/{order}/simulate-payment', [DashboardController::class, 'simulatePaymentWebhook'])->name('ui.orders.simulate-payment');
Route::post('/orders/{order}/dispatch-shipment', [DashboardController::class, 'dispatchShipment'])->name('ui.orders.dispatch-shipment');
Route::post('/orders/{order}/simulate-delivery', [DashboardController::class, 'simulateDelivery'])->name('ui.orders.simulate-delivery');
Route::post('/webhooks/{webhookEvent}/replay', [DashboardController::class, 'replayWebhook'])->name('webhooks.replay');
