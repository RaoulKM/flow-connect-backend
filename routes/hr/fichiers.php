<?php

use App\Http\Controllers\HR\ExportJobController;
use App\Http\Controllers\HR\ImportController;
use App\Http\Controllers\HR\ReportController;
use Illuminate\Support\Facades\Route;

Route::post('exports', [ReportController::class, 'export']);
Route::get('exports/{id}', [ReportController::class, 'download']);
Route::get('imports/employees/template', [ImportController::class, 'template']);
Route::post('imports/employees', [ImportController::class, 'employees']);
Route::post('export-jobs', [ExportJobController::class, 'create']);
Route::get('export-jobs/{id}', [ExportJobController::class, 'show']);
