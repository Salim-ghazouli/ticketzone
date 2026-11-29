<?php

declare(strict_types=1);

namespace App\Http\Resources\Gate;

use App\DTOs\Gate\RegisteredGateDeviceResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property RegisteredGateDeviceResult $resource
 */
final class RegisteredGateDeviceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'device_id' => $this->resource->device->id,
            'event_id' => $this->resource->device->event_id,
            'assigned_gate' => $this->resource->device->assigned_gate,
            'status' => $this->resource->device->status->value,
            'clock_drift_ms' => $this->resource->device->clock_drift_ms,
            'server_time_utc' => $this->resource->serverTimeUtc->toIso8601String(),
            // Returned once on registration; store securely in Flutter Secure Storage
            'device_token' => $this->resource->plainDeviceToken,
        ];
    }
}
