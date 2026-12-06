<?php

declare(strict_types=1);

namespace App\DTOs\Organizer;

use App\Enums\EventStatus;

final readonly class ListOrganizerEventsData
{
    public function __construct(
        public ?EventStatus $status,
        public ?string $search,
        public int $perPage,
    ) {
    }
}
