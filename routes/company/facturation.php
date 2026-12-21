<?php

use App\Http\Controllers\Company\BillingController as B;
use Illuminate\Support\Facades\Route;

Route::middleware('flow.auth:COMPANY_ADMIN')->group(function () {
    // Limité : ces deux routes testent des codes promo.
    Route::middleware('throttle:20,1')->group(function () {
        Route::post('billing/checkout', [B::class, 'checkout']);
        Route::post('billing/promo', [B::class, 'promo']);
    });
    Route::get('billing/payments', [B::class, 'payments']);
});
