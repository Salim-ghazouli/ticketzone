<?php

declare(strict_types=1);

namespace App\DTOs\Venue;

final readonly class UpdateVenueLayoutData
{
    /**
     * @param array<string, mixed> $layoutSchema
     * @param list<SeatDefinitionData> $seats
     */
    public function __construct(
        public int $layoutId,
        public int $actorUserId,
        public int $schemaVersion,
        public array $layoutSchema,
        public bool $isActive,
        public array $seats,
        public ?string $ipAddress,
    ) {
    }
}
