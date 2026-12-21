<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Les commandes sont dans app/Console/Commands ; ce fichier ne contient que leur planification.
Schedule::command('flow:deliver')->everyMinute()->withoutOverlapping();
Schedule::command('flow:reminders')->everyMinute()->withoutOverlapping();
Schedule::command('flow:export-jobs')->everyMinute()->withoutOverlapping();
Schedule::command('flow:purge-exports')->hourly()->withoutOverlapping();
Schedule::command('flow:billing-reminders')->dailyAt('08:00')->withoutOverlapping();
Schedule::call(function () {
    foreach ([1, 2] as $days) {
        Artisan::call('flow:close-day', ['date' => now()->subDays($days)->toDateString()]);
    }
})->dailyAt('04:00')->name('flow-close-days')->withoutOverlapping();
