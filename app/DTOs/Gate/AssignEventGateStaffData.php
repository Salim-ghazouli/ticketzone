<?php

declare(strict_types=1);

namespace App\DTOs\Gate;

final readonly class AssignEventGateStaffData
{
    public function __construct(
        public int $eventId,
        public int $staffUserId,
        public string $assignedGate,
        public ?string $ipAddress,
    ) {
    }
}
