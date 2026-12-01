<?php

declare(strict_types=1);

namespace App\Jobs\Waitlist;

use App\Enums\NotificationChannel;
use App\Events\Waitlist\WaitlistOfferCreated;
use App\Models\WaitlistEntry;
use App\Repositories\Contracts\NotificationOutboxRepositoryInterface;
use App\Repositories\Contracts\ResaleListingRepositoryInterface;
use App\Repositories\Contracts\WaitlistRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

final class ExpireWaitlistOffersJob implements ShouldQueue
{
    use Queueable;

    public function handle(
        WaitlistRepositoryInterface $waitlist,
        ResaleListingRepositoryInterface $listings,
        NotificationOutboxRepositoryInterface $outbox,
        Dispatcher $events,
        ConfigRepository $config,
    ): void {
        $now = CarbonImmutable::now('UTC');
        $batchSize = (int) $config->get('ticketzone.waitlist.expire_batch_size', 100);
        $offerTtl = (int) $config->get('ticketzone.waitlist.offer_ttl_minutes', 15);
        $expiredEntries = $waitlist->findExpiredOfferedEntries($now, $batchSize);

        foreach ($expiredEntries as $entry) {
            DB::transaction(static function () use ($entry, $waitlist, $listings, $outbox, $events, $now, $offerTtl): void {
                self::rotateOrRelease($entry, $waitlist, $listings, $outbox, $events, $now, $offerTtl);
            });
        }
    }

    private static function rotateOrRelease(
        WaitlistEntry $entry,
        WaitlistRepositoryInterface $waitlist,
        ResaleListingRepositoryInterface $listings,
        NotificationOutboxRepositoryInterface $outbox,
        Dispatcher $events,
        CarbonImmutable $now,
        int $offerTtl,
    ): void {
        if (! $waitlist->markExpiredAtomically($entry->id, $now) || $entry->offered_listing_id === null) {
            return;
        }

        $ctx = $listings->findListingContextForUpdate($entry->offered_listing_id);
        if ($ctx === null || (string) $ctx->listing_status !== 'reserved_waitlist') {
            return;
        }

        $nextWaiter = $waitlist->findNextWaitingEntryForUpdate(
            eventId: $entry->event_id,
            tierId: $entry->tier_id,
            excludeUserId: (int) $ctx->seller_user_id,
        );

        if ($nextWaiter !== null) {
            $newExpiry = $now->addMinutes($offerTtl);
            $listings->reserveForWaitlistUserAtomically($entry->offered_listing_id, $nextWaiter->user_id, $newExpiry, $now);
            $waitlist->markOfferedAtomically($nextWaiter->id, $entry->offered_listing_id, $newExpiry, $now);
            $log = $outbox->enqueue($nextWaiter->user_id, $nextWaiter->id, NotificationChannel::Push);
            $events->dispatch(new WaitlistOfferCreated($log->id, $nextWaiter->id, $entry->offered_listing_id));
            return;
        }

        $listings->releaseExpiredWaitlistReservationAtomically($entry->offered_listing_id, $now);
    }
}
