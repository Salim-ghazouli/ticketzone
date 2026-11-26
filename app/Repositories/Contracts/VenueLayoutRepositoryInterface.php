<?php
// app/Repositories/Contracts/VenueLayoutRepositoryInterface.php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Seat;
use App\Models\VenueLayout;
use Illuminate\Support\Collection;

interface VenueLayoutRepositoryInterface
{
    public function findByIdForVenue(int $layoutId, int $venueId): ?VenueLayout;

    /**
     * @return Collection<int, Seat>
     */
    public function getSeatsForLayout(int $layoutId): Collection;
}
