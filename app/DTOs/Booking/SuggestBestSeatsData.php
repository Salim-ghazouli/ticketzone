<?php

declare(strict_types=1);

namespace App\DTOs\Booking;

final readonly class SuggestBestSeatsData
{
    public function __construct(
        public int $eventId,
        public int $tierId,
        public int $seatCount,
    ) {
    }
}
