<?php

use App\Http\Controllers\PublicSite\PublicController as C;
use App\Http\Controllers\PublicSite\SupportController;
use Illuminate\Support\Facades\Route;

Route::get('plans', [C::class, 'plans']);
Route::post('contact', [C::class, 'contact'])->middleware('throttle:flow-contact');
Route::post('support/tickets', [C::class, 'ticket'])->middleware('flow.auth:COMPANY_ADMIN,HR,EMPLOYEE');
Route::middleware('flow.auth:COMPANY_ADMIN,HR,EMPLOYEE')->get('support/tickets', [SupportController::class, 'tickets']);
Route::middleware('flow.auth:COMPANY_ADMIN,HR,EMPLOYEE,SUPER_ADMIN')->group(function () {
    Route::get('support/tickets/{id}/replies', [SupportController::class, 'replies']);
    Route::post('support/tickets/{id}/replies', [SupportController::class, 'reply']);
});
