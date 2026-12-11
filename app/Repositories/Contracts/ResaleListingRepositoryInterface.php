<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Enums\ResaleListingStatus;
use App\Models\ResaleListing;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ResaleListingRepositoryInterface
{
    public function paginateForSeller(int $sellerUserId, int $perPage): \Illuminate\Contracts\Pagination\LengthAwarePaginator;
    public function createListing(
        string $ticketId,
        int $ticketVersionSnapshot,
        int $sellerUserId,
        string $currency,
        string $askingPrice,
        ResaleListingStatus $status,
        ?int $lockedByBuyerUserId,
        ?CarbonImmutable $lockExpiresAt,
    ): ResaleListing;

    public function findListingContextForUpdate(int $listingId): ?object;

    public function cancelActiveListingAtomically(int $listingId, int $sellerUserId, CarbonImmutable $now): bool;

    public function lockForPurchaseAtomically(
        int $listingId,
        int $buyerUserId,
        CarbonImmutable $now,
    ): bool;

    public function markSoldAtomically(int $listingId, CarbonImmutable $now): bool;

    public function reserveForWaitlistUserAtomically(
        int $listingId,
        int $waitlistUserId,
        CarbonImmutable $expiresAt,
        CarbonImmutable $now,
    ): bool;

    public function releaseExpiredWaitlistReservationAtomically(int $listingId, CarbonImmutable $now): bool;

    /**
     * @return LengthAwarePaginator<int, object>
     */
    public function paginatePublicActiveListings(int $eventId, ?int $tierId, int $perPage, CarbonImmutable $now): LengthAwarePaginator;
}
