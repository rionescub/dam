<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// Ranks contests and creates diplomas on their ceremony day. The other contest
// commands (contest:notify-end, contest:notify-new, contest:add-to-parent) are
// run by hand only. Needs the server cron: * * * * * php artisan schedule:run
Schedule::command('contest:update-results')->dailyAt('05:00')->withoutOverlapping();
