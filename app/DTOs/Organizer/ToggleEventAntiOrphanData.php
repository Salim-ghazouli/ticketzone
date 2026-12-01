<?php

declare(strict_types=1);

namespace App\DTOs\Organizer;

final readonly class ToggleEventAntiOrphanData
{
    public function __construct(
        public int $eventId,
        public int $actorUserId,
        public bool $antiOrphanEnabled,
        public ?string $ipAddress,
    ) {}
}
