<?php

use App\Http\Controllers\Webhooks\WebhookController as W;
use Illuminate\Support\Facades\Route;

Route::prefix('webhooks')->middleware('throttle:flow-webhook')->group(function () {
    Route::post('payment', [W::class, 'payment']);
    Route::post('delivery', [W::class, 'delivery']);
});
