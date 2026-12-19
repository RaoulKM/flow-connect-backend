<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HR\ReportController as R;
Route::post('exports',[R::class,'export']);
Route::get('exports/{id}',[R::class,'download']);
Route::get('imports/employees/template',[R::class,'template']);
Route::post('imports/employees',[R::class,'import']);
Route::post('export-jobs',[\App\Http\Controllers\HR\ExportJobController::class,'create']);
Route::get('export-jobs/{id}',[\App\Http\Controllers\HR\ExportJobController::class,'show']);
