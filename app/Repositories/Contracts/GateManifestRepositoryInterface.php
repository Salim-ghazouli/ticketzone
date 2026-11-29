<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\GateManifest;
use Carbon\CarbonImmutable;

interface GateManifestRepositoryInterface
{
    public function findLatestForEvent(int $eventId): ?GateManifest;

    public function nextManifestVersionForEventForUpdate(int $eventId): int;

    public function createManifest(
        int $eventId,
        string $kid,
        int $manifestVersion,
        string $storagePath,
        int $fileSizeBytes,
        string $payloadHash,
        string $serverSignature,
        CarbonImmutable $generatedAt,
    ): GateManifest;
}
