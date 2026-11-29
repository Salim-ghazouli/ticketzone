<?php

declare(strict_types=1);

namespace App\DTOs\Gate;

use App\Enums\GateScanResult;
use Carbon\CarbonImmutable;

final readonly class SyncScanItemData
{
    public function __construct(
        public string $scanUuid,
        public string $ticketId,
        public int $scannedVersion,
        public GateScanResult $localResult,
        public CarbonImmutable $scannedAt,
    ) {
    }
}
