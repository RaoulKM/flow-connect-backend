<?php

use App\Http\Controllers\HR\CorrectionController;
use App\Http\Controllers\HR\ReportController;
use Illuminate\Support\Facades\Route;

Route::get('reports/attendance', [ReportController::class, 'index']);
Route::get('attendance/events', [ReportController::class, 'events']);
Route::get('corrections', [CorrectionController::class, 'index']);
Route::post('corrections/{id}/decision', [CorrectionController::class, 'decide']);
