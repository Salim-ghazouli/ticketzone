<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Jobs\Booking\ReleaseExpiredHoldsJob;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new ReleaseExpiredHoldsJob())
    ->everyMinute()
    ->withoutOverlapping();

Schedule::job(new \App\Jobs\Payment\PaymentReconciliationJob())
    ->everyFiveMinutes()
    ->withoutOverlapping();