<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthController as C;
Route::prefix('auth')->middleware('throttle:flow-auth')->group(function(){
 Route::post('register',[C::class,'register']);
 Route::post('login',[C::class,'login']);
 Route::post('flow/identify',[C::class,'identify']);
 Route::post('flow/activate',[C::class,'activate']);
 Route::post('flow/login',[C::class,'flowLogin']);
});
Route::middleware('flow.auth')->group(function(){
 Route::get('me',[C::class,'me']);
 Route::post('auth/logout',[C::class,'logout']);
 Route::post('auth/refresh',[C::class,'refresh']);
});

Route::middleware(['flow.auth:COMPANY_ADMIN,HR,SUPER_ADMIN','throttle:flow-mfa'])->group(function(){
 Route::post('auth/mfa/setup',[\App\Http\Controllers\Auth\SecurityController::class,'setup']);
 Route::post('auth/mfa/enable',[\App\Http\Controllers\Auth\SecurityController::class,'enable']);
});
Route::middleware('flow.auth')->patch('me/locale',[\App\Http\Controllers\Auth\SecurityController::class,'locale']);
