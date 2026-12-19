<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PublicSite\PublicController as C;
Route::get('plans',[C::class,'plans']);
Route::post('contact',[C::class,'contact'])->middleware('throttle:flow-contact');
Route::post('support/tickets',[C::class,'ticket'])->middleware('flow.auth:COMPANY_ADMIN,HR,EMPLOYEE');
Route::middleware('flow.auth:COMPANY_ADMIN,HR,EMPLOYEE')->get('support/tickets',[\App\Http\Controllers\PublicSite\SupportController::class,'tickets']);
Route::middleware('flow.auth:COMPANY_ADMIN,HR,EMPLOYEE,SUPER_ADMIN')->group(function(){
 Route::get('support/tickets/{id}/replies',[\App\Http\Controllers\PublicSite\SupportController::class,'replies']);
 Route::post('support/tickets/{id}/replies',[\App\Http\Controllers\PublicSite\SupportController::class,'reply']);
});
