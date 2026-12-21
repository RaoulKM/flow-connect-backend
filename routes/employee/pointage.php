<?php

use App\Http\Controllers\Employee\AttendanceController as C;
use Illuminate\Support\Facades\Route;

Route::post('attendance/scans', [C::class, 'scan']);
Route::get('attendance/next', [C::class, 'next']);
Route::get('attendance', [C::class, 'history']);
Route::get('schedule', [C::class, 'schedule']);
Route::get('statistics', [C::class, 'statistics']);
Route::post('corrections', [C::class, 'correction']);
