<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\WaitlistEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

interface WaitlistRepositoryInterface
{
    public function paginateForUser(int $userId, int $perPage): \Illuminate\Contracts\Pagination\LengthAwarePaginator;
    public function hasActiveEntry(int $eventId, int $tierId, int $userId): bool;

    public function createWaitingEntry(int $eventId, int $tierId, int $userId): WaitlistEntry;

    public function findNextWaitingEntryForUpdate(int $eventId, int $tierId, int $excludeUserId): ?WaitlistEntry;

    public function markOfferedAtomically(
        int $waitlistEntryId,
        int $listingId,
        CarbonImmutable $offerExpiresAt,
        CarbonImmutable $now,
    ): bool;

    public function markFulfilledByListingAndUser(int $listingId, int $userId, CarbonImmutable $now): void;

    /**
     * @return Collection<int, WaitlistEntry>
     */
    public function findExpiredOfferedEntries(CarbonImmutable $now, int $limit): Collection;

    public function markExpiredAtomically(int $waitlistEntryId, CarbonImmutable $now): bool;
}
