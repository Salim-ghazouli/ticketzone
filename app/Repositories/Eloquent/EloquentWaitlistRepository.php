<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\WaitlistStatus;
use App\Models\WaitlistEntry;
use App\Repositories\Contracts\WaitlistRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class EloquentWaitlistRepository implements WaitlistRepositoryInterface
{
    private const COLUMNS = [
        'id',
        'event_id',
        'tier_id',
        'user_id',
        'status',
        'offered_listing_id',
        'offer_expires_at',
        'created_at',
        'updated_at',
    ];

    public function hasActiveEntry(int $eventId, int $tierId, int $userId): bool
    {
        return WaitlistEntry::query()
            ->where('event_id', $eventId)
            ->where('tier_id', $tierId)
            ->where('user_id', $userId)
            ->whereIn('status', [WaitlistStatus::Waiting->value, WaitlistStatus::Offered->value])
            ->exists();
    }

    public function createWaitingEntry(int $eventId, int $tierId, int $userId): WaitlistEntry
    {
        return WaitlistEntry::query()->create([
            'event_id' => $eventId,
            'tier_id' => $tierId,
            'user_id' => $userId,
            'status' => WaitlistStatus::Waiting,
            'offered_listing_id' => null,
            'offer_expires_at' => null,
        ]);
    }

    public function findNextWaitingEntryForUpdate(int $eventId, int $tierId, int $excludeUserId): ?WaitlistEntry
    {
        return WaitlistEntry::query()
            ->select(self::COLUMNS)
            ->where('event_id', $eventId)
            ->where('tier_id', $tierId)
            ->where('status', WaitlistStatus::Waiting->value)
            ->where('user_id', '!=', $excludeUserId)
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->lockForUpdate()
            ->first();
    }

    public function markOfferedAtomically(
        int $waitlistEntryId,
        int $listingId,
        CarbonImmutable $offerExpiresAt,
        CarbonImmutable $now,
    ): bool {
        $affected = WaitlistEntry::query()
            ->where('id', $waitlistEntryId)
            ->where('status', WaitlistStatus::Waiting->value)
            ->update([
                'status' => WaitlistStatus::Offered->value,
                'offered_listing_id' => $listingId,
                'offer_expires_at' => $offerExpiresAt,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }

    public function markFulfilledByListingAndUser(int $listingId, int $userId, CarbonImmutable $now): void
    {
        WaitlistEntry::query()
            ->where('offered_listing_id', $listingId)
            ->where('user_id', $userId)
            ->where('status', WaitlistStatus::Offered->value)
            ->update([
                'status' => WaitlistStatus::Fulfilled->value,
                'updated_at' => $now,
            ]);
    }

    /**
     * @return Collection<int, WaitlistEntry>
     */
    public function findExpiredOfferedEntries(CarbonImmutable $now, int $limit): Collection
    {
        return WaitlistEntry::query()
            ->select(self::COLUMNS)
            ->where('status', WaitlistStatus::Offered->value)
            ->where('offer_expires_at', '<', $now)
            ->orderBy('offer_expires_at', 'asc')
            ->limit($limit)
            ->get();
    }

    public function markExpiredAtomically(int $waitlistEntryId, CarbonImmutable $now): bool
    {
        $affected = WaitlistEntry::query()
            ->where('id', $waitlistEntryId)
            ->where('status', WaitlistStatus::Offered->value)
            ->update([
                'status' => WaitlistStatus::Expired->value,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }
    // أضف التنفيذ في app/Repositories/Eloquent/EloquentWaitlistRepository.php:
    public function paginateForUser(int $userId, int $perPage): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return DB::table('waitlist_entries AS w')
            ->join('events AS e', 'e.id', '=', 'w.event_id')
            ->join('event_ticket_tiers AS tt', 'tt.id', '=', 'w.tier_id')
            ->leftJoin('resale_listings AS rl', 'rl.id', '=', 'w.offered_listing_id')
            ->select([
                'w.id AS waitlist_entry_id',
                'w.event_id',
                'w.tier_id',
                'w.status',
                'w.offered_listing_id',
                'w.offer_expires_at',
                'w.created_at',
                'e.title AS event_title',
                'e.starts_at AS event_starts_at',
                'tt.name AS tier_name',
                'tt.currency',
                'tt.price AS tier_price',
                'rl.asking_price AS offered_asking_price',
            ])
            ->where('w.user_id', $userId)
            ->orderByRaw("CASE WHEN w.status = 'offered' THEN 0 WHEN w.status = 'waiting' THEN 1 ELSE 2 END")
            ->orderByDesc('w.created_at')
            ->paginate($perPage);
    }
}
