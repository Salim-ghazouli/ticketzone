<?php

declare(strict_types=1);

namespace App\DTOs\Organizer;

final readonly class UpdateEventSettingsData
{
    public function __construct(
        public int $eventId,
        public ?bool $antiOrphanEnabled,
        public ?int $maxHoldsPerUser,
        public ?bool $resaleAllowed,
        public ?string $maxResaleMarkupRatio,
        public ?int $resaleCutoffMinutes,
        public ?string $ipAddress,
    ) {
    }
}
