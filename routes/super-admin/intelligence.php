<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SuperAdmin\AdminController as C;
Route::get('intelligence',[C::class,'intelligence']);
Route::get('tickets',[C::class,'tickets']);
Route::patch('tickets/{id}',[C::class,'ticketStatus']);
