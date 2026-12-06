<?php

declare(strict_types=1);

namespace App\DTOs\Organizer;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class OrganizerTicketsListResult
{
    /**
     * @param LengthAwarePaginator<int, object> $tickets
     * @param array{total_issued: int, inside_venue_used: int, listed_for_resale: int, active_held_seats: int} $summary
     */
    public function __construct(
        public LengthAwarePaginator $tickets,
        public array $summary,
    ) {
    }
}
