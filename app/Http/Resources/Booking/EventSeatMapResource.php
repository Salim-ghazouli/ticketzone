<?php

declare(strict_types=1);

namespace App\Http\Resources\Booking;

use App\DTOs\Booking\EventSeatMapData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property EventSeatMapData $resource
 */
final class EventSeatMapResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'event_id' => $this->resource->event->id,
            'title' => $this->resource->event->title,
            'status' => $this->resource->event->status->value,
            'max_holds_per_user' => $this->resource->event->max_holds_per_user,
            'snapshot_schema_version' => $this->resource->event->snapshot_schema_version,
            'layout_snapshot' => $this->resource->event->layout_snapshot_json,
            'seats' => $this->resource->seats,
        ];
    }
}
