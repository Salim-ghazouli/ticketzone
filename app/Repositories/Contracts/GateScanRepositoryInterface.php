<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Enums\GateScanResult;
use Carbon\CarbonImmutable;

interface GateScanRepositoryInterface
{
    /**
     * @param list<string> $scanUuids
     * @return list<string>
     */
    public function findExistingScanUuids(array $scanUuids): array;

    public function createScan(
        string $scanUuid,
        string $ticketId,
        int $scannedVersion,
        int $gateDeviceId,
        GateScanResult $localResult,
        bool $isDuplicateConflict,
        CarbonImmutable $scannedAt,
        CarbonImmutable $syncedAt,
    ): int;
}
