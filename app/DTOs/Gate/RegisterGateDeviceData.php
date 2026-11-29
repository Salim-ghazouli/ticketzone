<?php

declare(strict_types=1);

namespace App\DTOs\Gate;

use Carbon\CarbonImmutable;

final readonly class RegisterGateDeviceData
{
    public function __construct(
        public int $eventId,
        public int $staffUserId,
        public string $assignedGate,
        public CarbonImmutable $deviceTimestamp,
        public ?string $ipAddress,
    ) {
    }
}
