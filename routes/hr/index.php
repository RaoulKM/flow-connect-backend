<?php

use Illuminate\Support\Facades\Route;

Route::prefix('company')->middleware('flow.auth:COMPANY_ADMIN,HR')->group(function () {
    require __DIR__.'/personnel.php';
    require __DIR__.'/horaires.php';
    require __DIR__.'/pointages.php';
    require __DIR__.'/fichiers.php';
});
