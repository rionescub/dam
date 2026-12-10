<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// Ranks contests and creates diplomas once their ceremony date and time has
// passed (the end of the day for a date-only ceremony date). The other contest
// commands (contest:notify-end, contest:notify-new, contest:add-to-parent) are
// run by hand only. Needs the server cron: * * * * * php artisan schedule:run
Schedule::command('contest:update-results')->everyFifteenMinutes()->withoutOverlapping();

// Video links can be made private or deleted after submitting: checked again
// every day while judges need them (submissions closed, ceremony not passed).
Schedule::command('works:check-videos')->dailyAt('04:00')->withoutOverlapping();
