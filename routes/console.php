<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('subot:sync-students')
    ->hourly()
    ->withoutOverlapping()
    ->when(fn () => filled(config('services.subot.base_url')) && filled(config('services.subot.api_token')));

Schedule::command('skillin:sync-certified-participants')
    ->hourly()
    ->withoutOverlapping()
    ->when(fn () => filled(config('services.lms_skillin.base_url')) && filled(config('services.lms_skillin.api_token')));
