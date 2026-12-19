<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Employee\AttendanceController as C;
Route::get('notifications',[C::class,'notifications']);
Route::patch('notifications/{id}',[C::class,'read']);
