<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gate;

use App\Http\Requests\Gate\DownloadGateManifestRequest;
use App\Http\Resources\Gate\GateManifestResource;
use App\Services\Gate\DownloadGateManifestService;

final readonly class DownloadGateManifestController
{
    public function __invoke(
        DownloadGateManifestRequest $request,
        DownloadGateManifestService $service,
    ): GateManifestResource {
        return new GateManifestResource($service->execute($request->toDto()));
    }
}
