<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::post('/webhooks/{webhookEvent}/replay', [DashboardController::class, 'replayWebhook'])->name('webhooks.replay');
