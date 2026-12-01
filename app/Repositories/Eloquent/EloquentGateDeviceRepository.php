<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\GateDeviceStatus;
use App\Models\GateDevice;
use App\Repositories\Contracts\GateDeviceRepositoryInterface;
use Carbon\CarbonImmutable;

final readonly class EloquentGateDeviceRepository implements GateDeviceRepositoryInterface
{
    private const COLUMNS = [
        'id',
        'event_id',
        'staff_user_id',
        'assigned_gate',
        'device_token_hash',
        'clock_drift_ms',
        'last_manifest_version',
        'status',
        'created_at',
        'updated_at',
    ];
    public function revokeAllActiveForStaffOnEvent(int $eventId, int $staffUserId, CarbonImmutable $now): int
    {
        return GateDevice::query()
            ->where('event_id', $eventId)
            ->where('staff_user_id', $staffUserId)
            ->where('status', GateDeviceStatus::Active->value)
            ->update([
                'status' => GateDeviceStatus::Revoked->value,
                'updated_at' => $now,
            ]);
    }
    public function createDevice(
        int $eventId,
        int $staffUserId,
        string $assignedGate,
        string $deviceTokenHash,
        int $clockDriftMs,
    ): GateDevice {
        return GateDevice::query()->create([
            'event_id' => $eventId,
            'staff_user_id' => $staffUserId,
            'assigned_gate' => $assignedGate,
            'device_token_hash' => $deviceTokenHash,
            'clock_drift_ms' => $clockDriftMs,
            'last_manifest_version' => 0,
            'status' => GateDeviceStatus::Active,
        ]);
    }

    public function findById(int $deviceId): ?GateDevice
    {
        return GateDevice::query()
            ->select(self::COLUMNS)
            ->where('id', $deviceId)
            ->first();
    }

    public function findActiveByEventAndTokenHash(int $eventId, string $tokenHash): ?GateDevice
    {
        return GateDevice::query()
            ->select(self::COLUMNS)
            ->where('event_id', $eventId)
            ->where('device_token_hash', $tokenHash)
            ->where('status', GateDeviceStatus::Active->value)
            ->first();
    }

    public function updateLastManifestVersion(int $deviceId, int $manifestVersion, CarbonImmutable $now): bool
    {
        $affected = GateDevice::query()
            ->where('id', $deviceId)
            ->where('status', GateDeviceStatus::Active->value)
            ->update([
                'last_manifest_version' => $manifestVersion,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }

    public function revokeDeviceAtomically(int $deviceId, CarbonImmutable $now): bool
    {
        $affected = GateDevice::query()
            ->where('id', $deviceId)
            ->where('status', GateDeviceStatus::Active->value)
            ->update([
                'status' => GateDeviceStatus::Revoked->value,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }
}
