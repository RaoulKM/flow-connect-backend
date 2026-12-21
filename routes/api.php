<?php

use Illuminate\Support\Facades\Route;

Route::pattern('id', '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}');
Route::prefix('v1')->group(function () {
    require __DIR__.'/public/index.php';
    require __DIR__.'/auth/index.php';
    require __DIR__.'/company/index.php';
    require __DIR__.'/hr/index.php';
    require __DIR__.'/employee/index.php';
    require __DIR__.'/terminal/index.php';
    require __DIR__.'/super-admin/index.php';
    require __DIR__.'/webhooks/index.php';
});
