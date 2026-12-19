<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HR\ReportController as R;
Route::get('reports/attendance',[R::class,'index']);
Route::get('attendance/events',[R::class,'events']);
Route::get('corrections',[R::class,'corrections']);
Route::post('corrections/{id}/decision',[R::class,'decision']);
