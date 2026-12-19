<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Terminal\TerminalController as C;
Route::prefix('terminal')->middleware('throttle:flow-terminal')->group(function(){Route::get('current',[C::class,'current']);Route::get('image',[C::class,'image']);});
