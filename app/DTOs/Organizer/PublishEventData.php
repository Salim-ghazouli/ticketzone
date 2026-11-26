<?php
// app/DTOs/Organizer/PublishEventData.php

declare(strict_types=1);

namespace App\DTOs\Organizer;

final readonly class PublishEventData
{
    /**
     * @param array<string, int> $sectionTierMap Map of [section_code => tier_id]
     */
    public function __construct(
        public int $eventId,
        public int $organizerUserId,
        public int $venueLayoutId,
        public array $sectionTierMap,
        public ?string $ipAddress,
    ) {}
}
