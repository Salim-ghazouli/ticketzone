<?php

declare(strict_types=1);

namespace App\Services\Resale;

use App\Repositories\Contracts\ResaleListingRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ListEventResaleListingsService
{
    public function __construct(
        private ResaleListingRepositoryInterface $listings,
    ) {
    }

    /**
     * @return LengthAwarePaginator<int, object>
     */
    public function execute(int $eventId, ?int $tierId, int $perPage): LengthAwarePaginator
    {
        return $this->listings->paginatePublicActiveListings($eventId, $tierId, $perPage, CarbonImmutable::now('UTC'));
    }
}
