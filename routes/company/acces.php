<?php

use App\Http\Controllers\Company\AccessController as A;
use Illuminate\Support\Facades\Route;

Route::middleware('flow.auth:COMPANY_ADMIN')->group(function () {
    Route::get('roles', [A::class, 'roles']);
    Route::put('roles/{id}', [A::class, 'permissions']);
    Route::post('employees/{id}/rotate-code', [A::class, 'revokeCode']);
    Route::put('employees/{id}/sites', [A::class, 'sites']);
});
