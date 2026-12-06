<?php

declare(strict_types=1);

namespace App\DTOs\Organizer;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class OrganizerEventsListResult
{
    /**
     * @param LengthAwarePaginator<int, object> $events
     * @param array{all: int, published: int, draft: int, completed: int, cancelled: int, sold_out: int} $counts
     */
    public function __construct(
        public LengthAwarePaginator $events,
        public array $counts,
    ) {
    }
}
