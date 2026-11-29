<?php

declare(strict_types=1);

namespace App\Http\Resources\Gate;

use App\DTOs\Gate\GateManifestDownloadResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property GateManifestDownloadResult $resource
 */
final class GateManifestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'manifest_id' => $this->resource->manifest->id,
            'event_id' => $this->resource->manifest->event_id,
            'manifest_version' => $this->resource->manifest->manifest_version,
            'kid' => $this->resource->manifest->kid,
            'file_size_bytes' => $this->resource->manifest->file_size_bytes,
            'payload_hash' => $this->resource->manifest->payload_hash,
            'server_signature' => $this->resource->manifest->server_signature,
            'generated_at' => $this->resource->manifest->generated_at->toIso8601String(),
            'payload' => $this->resource->payload,
        ];
    }
}
