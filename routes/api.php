<?php

use App\Http\Controllers\FedaPayWebhookController;
use App\Http\Controllers\OrderController;
use Illuminate\Support\Facades\Route;

Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:30,1');
Route::get('/orders/{order}', [OrderController::class, 'show']);

Route::post('/webhooks/fedapay', FedaPayWebhookController::class)->name('webhooks.fedapay');
