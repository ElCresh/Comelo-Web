<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('comelo:purge-deleted-households')->daily();
Schedule::command('comelo:off-daily-updates')->hourly()->between('8:00', '12:00')->timezone('UTC')->withoutOverlapping(180)->onOneServer();
