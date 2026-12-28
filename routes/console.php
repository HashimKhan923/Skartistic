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
Schedule::call(fn () => \App\Support\Finance::catchUp())->name('business-daily')->everyFifteenMinutes()->withoutOverlapping();
Schedule::call(fn () => \App\Support\Vault::runDue())->name('backups')->everyTenMinutes()->withoutOverlapping(120);
Schedule::call(fn () => \App\Models\Presence::where('seen_at', '<', now()->subDays(config('ops.presence.keep_days')))->delete())->name('forget-old-presence')->dailyAt('04:00');
Schedule::call(fn () => \App\Support\Mailroom::tick())->name('email-queue')->everyMinute()->withoutOverlapping(5);
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::forever('scheduler-seen', now()->timestamp))->name('heartbeat')->everyMinute();
