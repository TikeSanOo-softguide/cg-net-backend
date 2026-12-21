<?php

use App\Console\Commands\ExpireTopUpCards;
use App\Console\Commands\PurgeExpiredRetainedAccountData;
use App\Console\Commands\RunDailyLedgerHealthScan;
use App\Jobs\ProcessDuePushSchedulesJob;
use App\Jobs\ScanDueInternetBillsJob;
use App\Services\Notification\PushNotificationService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (PushNotificationService $service): void {
    if ($service->hasDueWork()) {
        ProcessDuePushSchedulesJob::dispatch();
    }
})
    ->name('process-due-push-schedules')
    ->everyMinute()
    ->withoutOverlapping(1)
    ->onOneServer();

Schedule::job(new ScanDueInternetBillsJob)->dailyAt('7:00')->withoutOverlapping()->onOneServer();

Schedule::command(ExpireTopUpCards::class)
    ->dailyAt('00:05')
    ->timezone(config('app.timezone'))
    ->sendOutputTo(storage_path('logs/top-up-card-expiration.log'))
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('sanctum:prune-expired --hours=24')->daily();

Schedule::command(PurgeExpiredRetainedAccountData::class)
    ->dailyAt('01:15')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('account-deletion:retry')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command(RunDailyLedgerHealthScan::class)
    ->dailyAt('16:00')
    ->appendOutputTo(storage_path('logs/ledger-health-scheduler-test.log'))
    ->withoutOverlapping()
    ->onOneServer();
