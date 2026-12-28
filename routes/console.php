<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('finance:daily', function () {
    \App\Support\Finance::daily();
    $this->info('Repeating expenses and depreciation are up to date.');
})->purpose('Create the repeating expenses and depreciation that are due');

\Illuminate\Support\Facades\Schedule::command('finance:daily')->dailyAt('00:10')->withoutOverlapping();
