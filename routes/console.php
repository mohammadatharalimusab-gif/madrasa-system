<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily DB backup 02:30 Asia/Dhaka, keep 14. Needs the scheduler cron on hosting.
Schedule::command('madrasa:backup --keep=14')->dailyAt('02:30')->timezone('Asia/Dhaka');
