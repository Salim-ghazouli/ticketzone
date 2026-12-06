<?php

declare(strict_types=1);

namespace App\Services\Venue;

use App\Models\Venue;
use App\Repositories\Contracts\VenueLayoutRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ListPublicVenuesService
{
    public function __construct(
        private VenueLayoutRepositoryInterface $venues,
    ) {
    }

    /**
     * @return LengthAwarePaginator<int, Venue>
     */
    public function execute(?string $city, ?string $search, int $perPage): LengthAwarePaginator
    {
        return $this->venues->paginatePublicVenues($city, $search, $perPage);
    }
}
