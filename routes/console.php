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

// أضف داخل routes/console.php
\Illuminate\Support\Facades\Schedule::job(new \App\Jobs\Waitlist\ExpireWaitlistOffersJob())
    ->everyMinute()
    ->withoutOverlapping();

\Illuminate\Support\Facades\Schedule::job(new \App\Jobs\Notifications\ProcessNotificationOutboxJob())
    ->everyMinute()
    ->withoutOverlapping();