<?php

declare(strict_types=1);

namespace App\Services\Resale;

use App\Repositories\Contracts\ResaleListingRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ListMyResaleListingsService
{
    public function __construct(
        private ResaleListingRepositoryInterface $listings,
    ) {
    }

    /**
     * @return LengthAwarePaginator<int, object>
     */
    public function execute(int $sellerUserId, int $perPage): LengthAwarePaginator
    {
        return $this->listings->paginateForSeller($sellerUserId, $perPage);
    }
}
