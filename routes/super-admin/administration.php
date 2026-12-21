<?php

use App\Http\Controllers\SuperAdmin\AdminController as C;
use Illuminate\Support\Facades\Route;

Route::get('overview', [C::class, 'overview']);
Route::get('organizations', [C::class, 'organizations']);
Route::patch('organizations/{id}', [C::class, 'status']);
Route::get('users', [C::class, 'users']);
Route::get('audit', [C::class, 'audit']);
