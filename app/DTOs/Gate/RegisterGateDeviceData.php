<?php

declare(strict_types=1);

namespace App\DTOs\Gate;

use App\Enums\UserRole;
use Carbon\CarbonImmutable;

final readonly class RegisterGateDeviceData
{
    public function __construct(
        public int $eventId,
        public int $staffUserId,
        public UserRole $actorRole,
        public ?string $assignedGate,
        public CarbonImmutable $deviceTimestamp,
        public ?string $ipAddress,
    ) {
    }
}
