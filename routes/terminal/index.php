<?php

use App\Http\Controllers\Terminal\TerminalController as C;
use Illuminate\Support\Facades\Route;

Route::prefix('terminal')->middleware('throttle:flow-terminal')->group(function () {
    Route::get('current', [C::class, 'current']);
    Route::get('image', [C::class, 'image']);
});
