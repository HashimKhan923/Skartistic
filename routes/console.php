<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('business:daily', function () {
    \App\Support\Finance::daily();
    $this->info('Contract invoices, repeating expenses and depreciation are up to date.');
})->purpose('Create the contract invoices, repeating expenses and depreciation that are due');

// These run inside the scheduler itself: the hosting account does not allow PHP to start other programs
foreach (\App\Support\Jobs::all() as $name => [, $every, , $stuck]) {
    $job = Schedule::call(fn () => \App\Support\Jobs::run($name))->name($name)->withoutOverlapping($stuck);
    $every >= 1440 ? $job->dailyAt('04:00') : $job->cron($every === 1 ? '* * * * *' : "*/$every * * * *");
}
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::forever('scheduler-seen', now()->timestamp))->name('heartbeat')->everyMinute();
