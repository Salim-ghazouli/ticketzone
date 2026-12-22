<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\EventPublished;
use App\Jobs\QueueNewEventNotificationsJob;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class DispatchNewEventNotificationsListener implements ShouldDispatchAfterCommit
{
    public function handle(EventPublished $event): void
    {
        QueueNewEventNotificationsJob::dispatch(
            eventId: $event->eventId,
            eventTitle: $event->eventTitle,
            categoryId: $event->categoryId,
            venueCity: $event->venueCity,
        );
    }
}
