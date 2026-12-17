<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Backstop for category URL changes that fire no model event. Independent of
// VENDORSYNC_SCHEDULE_ENABLED: redirects matter whether or not ingestion runs.
Schedule::command('catalogue:sync-redirects')->hourly()->withoutOverlapping();

// SEO: refresh the content fingerprints after each vendor import has finished (Safety Jogger at 02:15, Footsure at 07:20,
// Europe/London; their pictures are queued behind them, so the runs are offset by a couple of hours), then rewrite the sitemap
// files from them. The import writes straight to the tables, so this does not depend on model events. Independent of
// VENDORSYNC_SCHEDULE_ENABLED: with no import there is simply nothing to change.
foreach (['04:30', '09:45'] as $time) {
    Schedule::command('seo:fingerprint')
        ->dailyAt($time)->timezone('Europe/London')->withoutOverlapping()->onOneServer()
        ->onSuccess(fn () => Artisan::call('seo:sitemaps'));
}

// Horizon needs Redis, which only production has.
Schedule::command('horizon:snapshot')->everyFiveMinutes()->environments(['production']);
