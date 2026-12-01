<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\GateDevice;
use Carbon\CarbonImmutable;

interface GateDeviceRepositoryInterface
{
    public function createDevice(
        int $eventId,
        int $staffUserId,
        string $assignedGate,
        string $deviceTokenHash,
        int $clockDriftMs,
    ): GateDevice;
    public function revokeAllActiveForStaffOnEvent(int $eventId, int $staffUserId, CarbonImmutable $now): int;
    public function findById(int $deviceId): ?GateDevice;

    public function findActiveByEventAndTokenHash(int $eventId, string $tokenHash): ?GateDevice;

    public function updateLastManifestVersion(int $deviceId, int $manifestVersion, CarbonImmutable $now): bool;

    public function revokeDeviceAtomically(int $deviceId, CarbonImmutable $now): bool;
}
