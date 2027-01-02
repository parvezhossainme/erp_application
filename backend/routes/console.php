<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Logins die after `sanctum.idle_timeout` idle minutes; clear tokens idle for over a day.
Schedule::command('auth:prune-idle-tokens')->name('prune-idle-access-tokens')->daily();
