<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('metrics:collect')->everyMinute();
Schedule::command('services:check')->everyFiveMinutes();
Schedule::command('servers:sync-status')->everyFiveMinutes();
Schedule::command('backups:run')->hourly();
