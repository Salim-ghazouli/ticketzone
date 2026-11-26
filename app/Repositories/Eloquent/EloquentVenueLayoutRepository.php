<?php
// app/Repositories/Eloquent/EloquentVenueLayoutRepository.php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\Seat;
use App\Models\VenueLayout;
use App\Repositories\Contracts\VenueLayoutRepositoryInterface;
use Illuminate\Support\Collection;

final readonly class EloquentVenueLayoutRepository implements VenueLayoutRepositoryInterface
{
    public function findByIdForVenue(int $layoutId, int $venueId): ?VenueLayout
    {
        return VenueLayout::query()
            ->select(['id', 'venue_id', 'version', 'schema_version', 'layout_schema_json', 'is_active'])
            ->where('id', $layoutId)
            ->where('venue_id', $venueId)
            ->first();
    }

    /**
     * @return Collection<int, Seat>
     */
    public function getSeatsForLayout(int $layoutId): Collection
    {
        return Seat::query()
            ->select(['id', 'section_code', 'row_label', 'seat_index_in_row'])
            ->where('venue_layout_id', $layoutId)
            ->orderBy('id')
            ->get();
    }
}
