<?php

declare(strict_types=1);

namespace App\Services\Gate;

use App\DTOs\Auth\AuditEntryData;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\GateDeviceRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class RevokeGateDeviceService
{
    public function __construct(
        private GateDeviceRepositoryInterface $devices,
        private AuditLogRepositoryInterface $auditLogs,
    ) {
    }

    public function execute(int $deviceId, User $actor, ?string $ipAddress): void
    {
        $device = $this->devices->findById($deviceId);

        if ($device === null) {
            throw BusinessRuleViolationException::withCode('GATE_DEVICE_NOT_FOUND', 'Gate device not found.');
        }

        if (! Gate::forUser($actor)->allows('revoke', $device)) {
            throw new AuthorizationException('You are not authorized to revoke this gate device.');
        }

        DB::transaction(function () use ($device, $actor, $ipAddress): void {
            $revoked = $this->devices->revokeDeviceAtomically($device->id, CarbonImmutable::now('UTC'));

            if (! $revoked) {
                throw BusinessRuleViolationException::withCode('GATE_DEVICE_ALREADY_REVOKED', 'Gate device is already revoked.');
            }

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $actor->id,
                action: 'gate_device_revoked',
                entityType: 'gate_devices',
                entityId: (string) $device->id,
                metadata: ['event_id' => $device->event_id, 'assigned_gate' => $device->assigned_gate],
                ipAddress: $ipAddress,
            ));
        });
    }
}
