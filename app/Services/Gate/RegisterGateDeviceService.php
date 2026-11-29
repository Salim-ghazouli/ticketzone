<?php

declare(strict_types=1);

namespace App\Services\Gate;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Gate\RegisterGateDeviceData;
use App\DTOs\Gate\RegisteredGateDeviceResult;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\EventNotFoundException;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\GateDeviceRepositoryInterface;
use App\Repositories\Contracts\SeatHoldRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class RegisterGateDeviceService
{
    public function __construct(
        private SeatHoldRepositoryInterface $events,
        private GateDeviceRepositoryInterface $devices,
        private AuditLogRepositoryInterface $auditLogs,
        private ConfigRepository $config,
    ) {
    }

    public function execute(RegisterGateDeviceData $data): RegisteredGateDeviceResult
    {
        if ($this->events->findBookableEventById($data->eventId) === null) {
            throw EventNotFoundException::forId($data->eventId);
        }

        $serverNow = CarbonImmutable::now('UTC');
        $clockDriftMs = (int) $data->deviceTimestamp->diffInMilliseconds($serverNow, false);
        $maxDriftMs = (int) $this->config->get('ticketzone.gate.max_clock_drift_ms', 300000);

        if (abs($clockDriftMs) > $maxDriftMs) {
            throw BusinessRuleViolationException::withCode(
                'CLOCK_DRIFT_EXCEEDED',
                'Scanner device clock drift exceeds the allowed threshold. Sync device time and retry.',
                ['clock_drift_ms' => $clockDriftMs, 'max_allowed_ms' => $maxDriftMs],
            );
        }

        $plainToken = Str::random(64);
        $tokenHash = hash('sha256', $plainToken);

        $device = DB::transaction(function () use ($data, $tokenHash, $clockDriftMs) {
            $created = $this->devices->createDevice(
                eventId: $data->eventId,
                staffUserId: $data->staffUserId,
                assignedGate: $data->assignedGate,
                deviceTokenHash: $tokenHash,
                clockDriftMs: $clockDriftMs,
            );

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $data->staffUserId,
                action: 'gate_device_registered',
                entityType: 'gate_devices',
                entityId: (string) $created->id,
                metadata: ['event_id' => $data->eventId, 'assigned_gate' => $data->assignedGate],
                ipAddress: $data->ipAddress,
            ));

            return $created;
        });

        return new RegisteredGateDeviceResult($device, $plainToken, $serverNow);
    }
}
