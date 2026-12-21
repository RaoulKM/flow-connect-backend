<?php

use App\Http\Controllers\SuperAdmin\PlatformController as P;
use Illuminate\Support\Facades\Route;

Route::get('roadmap', [P::class, 'roadmap']);
Route::post('roadmap', [P::class, 'roadmapCreate']);
Route::patch('roadmap/{id}', [P::class, 'roadmapUpdate']);
Route::get('settings', [P::class, 'settings']);
Route::put('settings', [P::class, 'setting']);
Route::patch('plans/{id}', [P::class, 'planUpdate']);
Route::get('plans/{id}/versions', [P::class, 'planVersions']);
