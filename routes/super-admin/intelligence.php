<?php

use App\Http\Controllers\SuperAdmin\AdminController as C;
use Illuminate\Support\Facades\Route;

Route::get('intelligence', [C::class, 'intelligence']);
Route::get('tickets', [C::class, 'tickets']);
Route::patch('tickets/{id}', [C::class, 'ticketStatus']);
