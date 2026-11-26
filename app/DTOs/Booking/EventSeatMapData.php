<?php

declare(strict_types=1);

namespace App\DTOs\Booking;

use App\Models\Event;

final readonly class EventSeatMapData
{
    /**
     * @param list<array<string, mixed>> $seats
     */
    public function __construct(
        public Event $event,
        public array $seats,
    ) {
    }
}
