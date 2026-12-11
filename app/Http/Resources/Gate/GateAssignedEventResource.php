<?php

declare(strict_types=1);

namespace App\Http\Resources\Gate;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class GateAssignedEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var object $r */
        $r = $this->resource;

        return [
            'event_id' => (int) $r->event_id,
            'title' => (string) $r->title,
            'status' => (string) $r->status,
            'starts_at' => (string) $r->starts_at,
            'doors_open_at' => (string) $r->doors_open_at,
            'venue_name' => (string) $r->venue_name,
            'venue_city' => (string) $r->venue_city,
            'assigned_gate' => (string) $r->assigned_gate,
        ];
    }
}
