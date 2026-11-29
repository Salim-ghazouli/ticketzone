<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gate;

use App\Http\Requests\Gate\SyncGateScansRequest;
use App\Http\Resources\Gate\GateScanSyncResultResource;
use App\Services\Gate\SyncGateScansService;

final readonly class SyncGateScansController
{
    public function __invoke(
        SyncGateScansRequest $request,
        SyncGateScansService $service,
    ): GateScanSyncResultResource {
        return new GateScanSyncResultResource($service->execute($request->toDto()));
    }
}
