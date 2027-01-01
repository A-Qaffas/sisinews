<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * The scheduler needs ONE cron line on the server (deploy/README.md, "Top info bar"):
 *   * * * * * cd /home/wxr46gn9f7ld/sisi.news && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
 * Off the full hour and half hour, where every other site's cron job runs.
 */

// Top info bar: Cairo weather and gold (masrawy.com) twice an hour, the dollar every four hours (the source updates once a day).
Schedule::command('sisi:info-bar --only=weather')->cron('7,37 * * * *')->withoutOverlapping(10);
Schedule::command('sisi:info-bar --only=rate')->cron('13 */4 * * *')->withoutOverlapping(10);
Schedule::command('sisi:info-bar --only=gold')->cron('3,33 * * * *')->withoutOverlapping(10);

// Matches card on the home page (Egyptian teams; TheSportsDB and ESPN): all fixtures every four hours, running scores every ten minutes while a match is on.
Schedule::command('sisi:matches')->cron('47 */4 * * *')->withoutOverlapping(10);
Schedule::command('sisi:matches --live')->cron('5-59/10 * * * *')->withoutOverlapping(10);

// Readership tables: hourly read buckets older than 8 days, visitor hashes older than yesterday (deploy/README.md, "Readership").
// Page-cache files of URLs nobody asked for in the last hour (App\Support\PageCache).
Schedule::command('sisi:prune-page-cache')->hourlyAt(23)->withoutOverlapping(10);
Schedule::command('sisi:prune-analytics')->dailyAt('03:17')->withoutOverlapping(10);
