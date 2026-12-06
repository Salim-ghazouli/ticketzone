<?php

declare(strict_types=1);

namespace App\DTOs\Venue;

final readonly class SeatDefinitionData
{
    public function __construct(
        public string $sectionCode,
        public string $rowLabel,
        public int $seatIndexInRow,
        public string $seatNumber,
        public float $xCoord,
        public float $yCoord,
        public string $qualityScore,
    ) {
    }
}
