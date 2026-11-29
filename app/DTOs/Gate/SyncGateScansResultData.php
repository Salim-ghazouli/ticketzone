<?php

declare(strict_types=1);

namespace App\DTOs\Gate;

final readonly class SyncGateScansResultData
{
    /**
     * @param list<string> $conflictScanUuids
     */
    public function __construct(
        public int $processedCount,
        public int $alreadySyncedCount,
        public int $duplicateConflictsCount,
        public array $conflictScanUuids,
    ) {
    }
}
