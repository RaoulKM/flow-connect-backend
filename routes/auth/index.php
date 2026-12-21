<?php

use App\Http\Controllers\Auth\AuthController as C;
use App\Http\Controllers\Auth\SecurityController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->middleware('throttle:flow-auth')->group(function () {
    Route::post('register', [C::class, 'register']);
    Route::post('login', [C::class, 'login']);
    Route::post('google', [C::class, 'google']);
    Route::post('flow/identify', [C::class, 'identify']);
    Route::post('flow/activate', [C::class, 'activate']);
    Route::post('flow/login', [C::class, 'flowLogin']);
});
Route::middleware('flow.auth')->group(function () {
    Route::get('me', [C::class, 'me']);
    Route::post('auth/logout', [C::class, 'logout']);
    Route::post('auth/refresh', [C::class, 'refresh']);
});

Route::middleware(['flow.auth:COMPANY_ADMIN,HR,SUPER_ADMIN', 'throttle:flow-mfa'])->group(function () {
    Route::post('auth/mfa/setup', [SecurityController::class, 'setup']);
    Route::post('auth/mfa/enable', [SecurityController::class, 'enable']);
});
Route::middleware('flow.auth')->patch('me/locale', [SecurityController::class, 'locale']);
