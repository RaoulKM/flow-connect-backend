<?php

use App\Http\Controllers\Employee\NotificationController;
use Illuminate\Support\Facades\Route;

Route::get('notifications', [NotificationController::class, 'index']);
Route::patch('notifications/{id}', [NotificationController::class, 'read']);
