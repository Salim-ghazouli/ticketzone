<?php

declare(strict_types=1);

namespace App\DTOs\Booking;

final readonly class SuggestedSeatsResultData
{
    /**
     * @param list<array<string, mixed>> $seats
     */
    public function __construct(
        public int $eventId,
        public int $tierId,
        public string $sectionCode,
        public string $rowLabel,
        public string $averageQualityScore,
        public string $currency,
        public string $totalPrice,
        public bool $avoidsOrphanSeat,
        public array $seats,
    ) {
    }
}
