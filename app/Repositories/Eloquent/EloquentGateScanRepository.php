<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\GateScanResult;
use App\Repositories\Contracts\GateScanRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class EloquentGateScanRepository implements GateScanRepositoryInterface
{
    /**
     * @param list<string> $scanUuids
     * @return list<string>
     */
    public function findExistingScanUuids(array $scanUuids): array
    {
        if ($scanUuids === []) {
            return [];
        }

        /** @var list<string> $existing */
        $existing = DB::table('gate_scans')
            ->whereIn('scan_uuid', $scanUuids)
            ->pluck('scan_uuid')
            ->map(static fn ($uuid): string => (string) $uuid)
            ->values()
            ->all();

        return $existing;
    }

    public function createScan(
        string $scanUuid,
        string $ticketId,
        int $scannedVersion,
        int $gateDeviceId,
        GateScanResult $localResult,
        bool $isDuplicateConflict,
        CarbonImmutable $scannedAt,
        CarbonImmutable $syncedAt,
    ): int {
        return DB::table('gate_scans')->insertGetId([
            'scan_uuid' => $scanUuid,
            'ticket_id' => $ticketId,
            'scanned_version' => $scannedVersion,
            'gate_device_id' => $gateDeviceId,
            'local_result' => $localResult->value,
            'is_duplicate_conflict' => $isDuplicateConflict,
            'scanned_at' => $scannedAt,
            'synced_at' => $syncedAt,
        ]);
    }
}
