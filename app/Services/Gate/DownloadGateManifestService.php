<?php

declare(strict_types=1);

namespace App\Services\Gate;

use App\DTOs\Gate\DownloadManifestData;
use App\DTOs\Gate\GateManifestDownloadResult;
use App\Models\GateDevice;
use App\Models\GateManifest;
use App\Repositories\Contracts\GateDeviceRepositoryInterface;
use App\Repositories\Contracts\GateManifestRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use App\Services\Ticket\TicketQrSigner;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final readonly class DownloadGateManifestService
{
    public function __construct(
        private GateDeviceRepositoryInterface $devices,
        private GateManifestRepositoryInterface $manifests,
        private TicketRepositoryInterface $tickets,
        private TicketQrSigner $signer,
        private ConfigRepository $config,
    ) {
    }

    public function execute(DownloadManifestData $data): GateManifestDownloadResult
    {
        $device = $this->authenticateDevice($data->eventId, $data->staffUserId, $data->plainDeviceToken);
        $disk = (string) $this->config->get('ticketzone.gate.manifest_disk', 'local');

        $manifest = $data->forceRefresh ? null : $this->manifests->findLatestForEvent($data->eventId);

        if ($manifest === null || ! Storage::disk($disk)->exists($manifest->storage_path)) {
            $manifest = $this->generateNewManifest($data->eventId, $disk);
        }

        $this->devices->updateLastManifestVersion($device->id, $manifest->manifest_version, CarbonImmutable::now('UTC'));

        /** @var string $rawJson */
        $rawJson = Storage::disk($disk)->get($manifest->storage_path);
        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($rawJson, true, 512, JSON_THROW_ON_ERROR);

        return new GateManifestDownloadResult($manifest, $decoded);
    }

    private function authenticateDevice(int $eventId, int $staffUserId, string $plainToken): GateDevice
    {
        $tokenHash = hash('sha256', $plainToken);
        $device = $this->devices->findActiveByEventAndTokenHash($eventId, $tokenHash);

        if ($device === null || $device->staff_user_id !== $staffUserId) {
            throw new AuthorizationException('Invalid or revoked gate scanner device.');
        }

        return $device;
    }

    private function generateNewManifest(int $eventId, string $disk): GateManifest
    {
        $kid = $this->signer->activeKid();
        $this->tickets->ensureActiveSigningKey($kid, $this->signer->activePublicKeyBase64());

        return DB::transaction(function () use ($eventId, $kid, $disk): GateManifest {
            $now = CarbonImmutable::now('UTC');
            $nextVersion = $this->manifests->nextManifestVersionForEventForUpdate($eventId);

            $payload = [
                'event_id' => $eventId,
                'manifest_version' => $nextVersion,
                'generated_at' => $now->toIso8601String(),
                'signing_keys' => $this->tickets->getVerifiableSigningKeys(),
                'tickets' => $this->tickets->getManifestEntriesForEvent($eventId),
            ];

            $json = json_encode($payload, JSON_THROW_ON_ERROR);
            $payloadHash = hash('sha256', $json);
            $serverSignature = $this->signer->signPayload($payloadHash);

            $dir = trim((string) $this->config->get('ticketzone.gate.manifest_directory', 'manifests'), '/');
            $path = sprintf('%s/event_%d_v%d.json', $dir, $eventId, $nextVersion);
            Storage::disk($disk)->put($path, $json);

            return $this->manifests->createManifest(
                eventId: $eventId,
                kid: $kid,
                manifestVersion: $nextVersion,
                storagePath: $path,
                fileSizeBytes: strlen($json),
                payloadHash: $payloadHash,
                serverSignature: $serverSignature,
                generatedAt: $now,
            );
        });
    }
}
