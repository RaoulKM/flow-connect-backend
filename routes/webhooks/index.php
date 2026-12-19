<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Webhooks\WebhookController as W;
Route::prefix('webhooks')->middleware('throttle:flow-webhook')->group(function(){
 Route::post('payment',[W::class,'payment']);
 Route::post('delivery',[W::class,'delivery']);
});
