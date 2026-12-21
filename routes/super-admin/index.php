<?php

use Illuminate\Support\Facades\Route;

Route::prefix('admin')->middleware('flow.auth:SUPER_ADMIN')->group(function () {
    require __DIR__.'/administration.php';
    require __DIR__.'/saas.php';
    require __DIR__.'/intelligence.php';
    require __DIR__.'/plateforme.php';
});
