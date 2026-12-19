<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Company\BillingController as B;
Route::middleware('flow.auth:COMPANY_ADMIN')->group(function(){
 Route::post('billing/checkout',[B::class,'checkout']);
 Route::get('billing/payments',[B::class,'payments']);
 Route::post('billing/cancel',[B::class,'cancel']);
});
