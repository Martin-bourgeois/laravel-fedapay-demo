<?php

use App\Http\Controllers\PaymentCallbackController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'name' => 'Laravel FedaPay demo',
    'docs' => 'https://github.com/Martin-bourgeois/laravel-fedapay-demo',
]));

Route::get('/payment/callback', PaymentCallbackController::class)->name('payment.callback');
