<?php

use App\Http\Controllers\HR\ScheduleController as S;
use Illuminate\Support\Facades\Route;

Route::get('schedule/templates', [S::class, 'templates']);
Route::post('schedule/templates', [S::class, 'template']);
Route::get('schedule/assignments', [S::class, 'assignments']);
Route::post('schedule/assignments', [S::class, 'assign']);
Route::get('schedule/overrides', [S::class, 'overrides']);
Route::post('schedule/overrides', [S::class, 'override']);

Route::patch('schedule/assignments/{id}', [S::class, 'endAssignment']);
