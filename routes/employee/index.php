<?php

use Illuminate\Support\Facades\Route;

Route::prefix('employee')->middleware('flow.auth:EMPLOYEE')->group(function () {
    require __DIR__.'/pointage.php';
    require __DIR__.'/notifications.php';
});
