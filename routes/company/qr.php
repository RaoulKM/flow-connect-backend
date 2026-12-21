<?php

use App\Http\Controllers\Company\QrController as Q;
use Illuminate\Support\Facades\Route;

Route::middleware('flow.auth:COMPANY_ADMIN')->group(function () {
    Route::get('qr/stations', [Q::class, 'index']);
    Route::post('qr/stations', [Q::class, 'create']);
    Route::patch('qr/stations/{id}', [Q::class, 'update']);
    Route::post('qr/stations/{id}/token', [Q::class, 'rotateToken']);
    Route::get('qr/stations/{id}/current', [Q::class, 'current']);
    Route::get('qr/stations/{id}/image', [Q::class, 'image']);
    Route::get('qr/stations/{id}/poster', [Q::class, 'poster']);
});
