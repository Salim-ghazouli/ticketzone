<?php

declare(strict_types=1);

namespace App\DTOs\Gate;

use App\Models\GateDevice;
use Carbon\CarbonImmutable;

final readonly class RegisteredGateDeviceResult
{
    public function __construct(
        public GateDevice $device,
        #[\SensitiveParameter]
        public string $plainDeviceToken,
        public CarbonImmutable $serverTimeUtc,
    ) {
    }
}
