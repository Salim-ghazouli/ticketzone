<?php

declare(strict_types=1);

namespace App\Http\Controllers\Venue;

use App\Http\Resources\Venue\VenueLayoutSummaryResource;
use App\Services\Venue\ListVenueLayoutsService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListVenueLayoutsController
{
    public function __invoke(
        int $venueId,
        ListVenueLayoutsService $service,
    ): AnonymousResourceCollection {
        return VenueLayoutSummaryResource::collection($service->execute($venueId));
    }
}
