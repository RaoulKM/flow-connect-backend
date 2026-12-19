<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SuperAdmin\AdminController as C;
Route::get('plans',[C::class,'plans']);
Route::post('plans',[C::class,'plan']);
Route::get('subscriptions',[C::class,'subscriptions']);
Route::post('subscriptions',[C::class,'subscription']);
