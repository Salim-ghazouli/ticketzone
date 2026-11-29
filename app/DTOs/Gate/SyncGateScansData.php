<?php

declare(strict_types=1);

namespace App\DTOs\Gate;

final readonly class SyncGateScansData
{
    /**
     * @param list<SyncScanItemData> $scans
     */
    public function __construct(
        public int $eventId,
        public int $staffUserId,
        #[\SensitiveParameter]
        public string $plainDeviceToken,
        public array $scans,
        public ?string $ipAddress,
    ) {
    }
}
