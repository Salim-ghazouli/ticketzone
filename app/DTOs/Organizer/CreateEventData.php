<?php
// app/DTOs/Organizer/CreateEventData.php

declare(strict_types=1);

namespace App\DTOs\Organizer;

use Carbon\CarbonImmutable;

final readonly class CreateEventData
{
    /**
     * @param list<TierDefinitionData> $tiers
     */
    public function __construct(
        public int $organizerUserId,
        public int $venueId,
        public int $categoryId,
        public string $title,
        public ?string $description,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $doorsOpenAt,
        public bool $resaleAllowed,
        public string $maxResaleMarkupRatio,
        public int $resaleCutoffMinutes,
        public int $maxHoldsPerUser,
        public array $tiers,
        public ?string $ipAddress,
    ) {}
}
