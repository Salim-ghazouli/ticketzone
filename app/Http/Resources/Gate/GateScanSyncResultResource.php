<?php

declare(strict_types=1);

namespace App\Http\Resources\Gate;

use App\DTOs\Gate\SyncGateScansResultData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property SyncGateScansResultData $resource
 */
final class GateScanSyncResultResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'processed_count' => $this->resource->processedCount,
            'already_synced_count' => $this->resource->alreadySyncedCount,
            'duplicate_conflicts_count' => $this->resource->duplicateConflictsCount,
            'conflict_scan_uuids' => $this->resource->conflictScanUuids,
        ];
    }
}
