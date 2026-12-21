<?php

use App\Http\Controllers\SuperAdmin\AdminController as C;
use App\Http\Controllers\SuperAdmin\PromoController as Promo;
use Illuminate\Support\Facades\Route;

Route::get('plans', [C::class, 'plans']);
Route::post('plans', [C::class, 'plan']);
Route::get('subscriptions', [C::class, 'subscriptions']);
Route::post('subscriptions', [C::class, 'subscription']);
Route::get('promos', [Promo::class, 'index']);
Route::post('promos', [Promo::class, 'create']);
Route::patch('promos/{id}', [Promo::class, 'update']);
