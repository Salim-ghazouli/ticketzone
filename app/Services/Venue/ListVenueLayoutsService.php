<?php

declare(strict_types=1);

namespace App\Services\Venue;

use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Repositories\Contracts\VenueLayoutRepositoryInterface;
use Illuminate\Support\Collection;

final readonly class ListVenueLayoutsService
{
    public function __construct(
        private VenueLayoutRepositoryInterface $layouts,
    ) {
    }

    /**
     * @return Collection<int, object>
     */
    public function execute(int $venueId): Collection
    {
        if ($this->layouts->findVenueById($venueId) === null) {
            throw BusinessRuleViolationException::withCode('VENUE_NOT_FOUND', 'Venue not found.');
        }

        return $this->layouts->listLayoutsWithSummaryForVenue($venueId);
    }
}
