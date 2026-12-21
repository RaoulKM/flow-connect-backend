<?php

use App\Http\Controllers\HR\EmployeeController as E;
use Illuminate\Support\Facades\Route;

Route::get('employees', [E::class, 'index']);
Route::post('employees', [E::class, 'create']);
Route::get('employees/{id}', [E::class, 'show']);
Route::patch('employees/{id}', [E::class, 'update']);
Route::post('employees/{id}/suspend', [E::class, 'suspend']);
Route::post('employees/{id}/reactivate', [E::class, 'reactivate']);
Route::post('employees/{id}/invitations', [E::class, 'invite']);
Route::get('invitations', [E::class, 'invitations']);
Route::post('invitations/{id}/resend', [E::class, 'resend']);
