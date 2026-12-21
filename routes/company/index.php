<?php

use Illuminate\Support\Facades\Route;

Route::prefix('company')->group(function () {
    require __DIR__.'/organisation.php';
    require __DIR__.'/qr.php';
    require __DIR__.'/acces.php';
    require __DIR__.'/facturation.php';
});
