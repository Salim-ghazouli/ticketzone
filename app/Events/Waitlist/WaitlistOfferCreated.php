<?php

declare(strict_types=1);

namespace App\Events\Waitlist;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final readonly class WaitlistOfferCreated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $notificationLogId,
        public int $waitlistEntryId,
        public int $resaleListingId,
    ) {
    }
}
