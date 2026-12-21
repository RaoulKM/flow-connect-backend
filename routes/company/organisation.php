<?php

use App\Http\Controllers\Company\OrganizationController as O;
use Illuminate\Support\Facades\Route;

Route::middleware('flow.auth:COMPANY_ADMIN,HR')->group(function () {
    Route::get('subscription', [O::class, 'subscription']);
    Route::get('dashboard', [O::class, 'dashboard']);
    Route::get('profile', [O::class, 'profile']);
    Route::get('{resource}', [O::class, 'list'])->whereIn('resource', ['sites', 'departments']);
    Route::post('{resource}', [O::class, 'create'])->whereIn('resource', ['sites', 'departments']);
    Route::patch('{resource}/{id}', [O::class, 'edit'])->whereIn('resource', ['sites', 'departments']);
});
Route::middleware('flow.auth:COMPANY_ADMIN')->group(function () {
    Route::patch('profile', [O::class, 'update']);
    Route::get('profile/logo', [O::class, 'showLogo']);
    Route::post('profile/logo', [O::class, 'logo']);
    Route::post('hr', [O::class, 'hr']);
});
