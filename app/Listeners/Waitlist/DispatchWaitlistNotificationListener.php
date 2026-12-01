<?php

declare(strict_types=1);

namespace App\Listeners\Waitlist;

use App\Events\Waitlist\WaitlistOfferCreated;
use App\Jobs\Notifications\ProcessNotificationOutboxJob;
use Illuminate\Contracts\Queue\ShouldQueue;

final  class DispatchWaitlistNotificationListener implements ShouldQueue
{
    public string $queue = 'notifications';

    public function handle(WaitlistOfferCreated $event): void
    {
        ProcessNotificationOutboxJob::dispatch()->onQueue('notifications');
    }
}
