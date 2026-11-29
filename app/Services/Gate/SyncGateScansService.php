<?php

declare(strict_types=1);

namespace App\Services\Gate;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Gate\SyncGateScansData;
use App\DTOs\Gate\SyncGateScansResultData;
use App\DTOs\Gate\SyncScanItemData;
use App\Enums\GateScanResult;
use App\Models\GateDevice;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\GateDeviceRepositoryInterface;
use App\Repositories\Contracts\GateScanRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final readonly class SyncGateScansService
{
    public function __construct(
        private GateDeviceRepositoryInterface $devices,
        private GateScanRepositoryInterface $scans,
        private TicketRepositoryInterface $tickets,
        private AuditLogRepositoryInterface $auditLogs,
    ) {
    }

    public function execute(SyncGateScansData $data): SyncGateScansResultData
    {
        $device = $this->authenticateDevice($data->eventId, $data->staffUserId, $data->plainDeviceToken);

        return DB::transaction(fn (): SyncGateScansResultData => $this->processBatch($device, $data));
    }

    private function authenticateDevice(int $eventId, int $staffUserId, string $plainToken): GateDevice
    {
        $tokenHash = hash('sha256', $plainToken);
        $device = $this->devices->findActiveByEventAndTokenHash($eventId, $tokenHash);

        if ($device === null || $device->staff_user_id !== $staffUserId) {
            throw new AuthorizationException('Invalid or revoked gate scanner device.');
        }

        return $device;
    }

    private function processBatch(GateDevice $device, SyncGateScansData $data): SyncGateScansResultData
    {
        $now = CarbonImmutable::now('UTC');
        $incomingUuids = array_map(static fn (SyncScanItemData $s): string => $s->scanUuid, $data->scans);
        $existingLookup = array_flip($this->scans->findExistingScanUuids($incomingUuids));

        $processed = 0;
        $alreadySynced = 0;
        $conflictUuids = [];

        foreach ($data->scans as $scan) {
            if (isset($existingLookup[$scan->scanUuid])) {
                $alreadySynced++;
                continue;
            }

            $isConflict = $this->syncSingleScan($device, $scan, $data->ipAddress, $now);
            $processed++;

            if ($isConflict) {
                $conflictUuids[] = $scan->scanUuid;
            }
        }

        return new SyncGateScansResultData($processed, $alreadySynced, count($conflictUuids), $conflictUuids);
    }

    private function syncSingleScan(
        GateDevice $device,
        SyncScanItemData $scan,
        ?string $ipAddress,
        CarbonImmutable $now,
    ): bool {
        $isDuplicateConflict = false;

        if ($scan->localResult === GateScanResult::Accepted) {
            $markedUsed = $this->tickets->markUsedAtomically(
                ticketId: $scan->ticketId,
                eventId: $device->event_id,
                expectedVersion: $scan->scannedVersion,
                usedAt: $scan->scannedAt,
                now: $now,
            );

            // If conditional UPDATE returns 0, ticket was already used at another gate or superseded by resale
            $isDuplicateConflict = ! $markedUsed;
        }

        $this->scans->createScan(
            scanUuid: $scan->scanUuid,
            ticketId: $scan->ticketId,
            scannedVersion: $scan->scannedVersion,
            gateDeviceId: $device->id,
            localResult: $scan->localResult,
            isDuplicateConflict: $isDuplicateConflict,
            scannedAt: $scan->scannedAt,
            syncedAt: $now,
        );

        if ($isDuplicateConflict) {
            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $device->staff_user_id,
                action: 'duplicate_gate_scan_detected',
                entityType: 'tickets',
                entityId: $scan->ticketId,
                metadata: [
                    'scan_uuid' => $scan->scanUuid,
                    'gate_device_id' => $device->id,
                    'assigned_gate' => $device->assigned_gate,
                    'scanned_version' => $scan->scannedVersion,
                ],
                ipAddress: $ipAddress,
            ));
        }

        return $isDuplicateConflict;
    }
}
