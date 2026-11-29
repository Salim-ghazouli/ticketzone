<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\GateManifest;
use App\Repositories\Contracts\GateManifestRepositoryInterface;
use Carbon\CarbonImmutable;

final readonly class EloquentGateManifestRepository implements GateManifestRepositoryInterface
{
    private const COLUMNS = [
        'id',
        'event_id',
        'kid',
        'manifest_version',
        'storage_path',
        'file_size_bytes',
        'payload_hash',
        'server_signature',
        'generated_at',
    ];

    public function findLatestForEvent(int $eventId): ?GateManifest
    {
        return GateManifest::query()
            ->select(self::COLUMNS)
            ->where('event_id', $eventId)
            ->orderByDesc('manifest_version')
            ->first();
    }

    public function nextManifestVersionForEventForUpdate(int $eventId): int
    {
        $latest = GateManifest::query()
            ->select(['manifest_version'])
            ->where('event_id', $eventId)
            ->orderByDesc('manifest_version')
            ->lockForUpdate()
            ->first();

        return $latest !== null ? ($latest->manifest_version + 1) : 1;
    }

    public function createManifest(
        int $eventId,
        string $kid,
        int $manifestVersion,
        string $storagePath,
        int $fileSizeBytes,
        string $payloadHash,
        string $serverSignature,
        CarbonImmutable $generatedAt,
    ): GateManifest {
        return GateManifest::query()->create([
            'event_id' => $eventId,
            'kid' => $kid,
            'manifest_version' => $manifestVersion,
            'storage_path' => $storagePath,
            'file_size_bytes' => $fileSizeBytes,
            'payload_hash' => $payloadHash,
            'server_signature' => $serverSignature,
            'generated_at' => $generatedAt,
        ]);
    }
}
