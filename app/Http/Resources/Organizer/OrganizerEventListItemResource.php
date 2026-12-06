<?php

declare(strict_types=1);

namespace App\Http\Resources\Organizer;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class OrganizerEventListItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var object $r */
        $r = $this->resource;
        $total = (int) $r->total_seats;
        $sold = (int) $r->sold_seats;
        $percent = $total > 0 ? bcdiv(bcmul((string) $sold, '100', 2), (string) $total, 2) : '0.00';

        return [
            'id' => (int) $r->id,
            'title' => (string) $r->title,
            'status' => (string) $r->status,
            'starts_at' => (string) $r->starts_at,
            'doors_open_at' => (string) $r->doors_open_at,
            'venue_id' => (int) $r->venue_id,
            'venue_layout_id' => $r->venue_layout_id !== null ? (int) $r->venue_layout_id : null,
            'anti_orphan_enabled' => (bool) $r->anti_orphan_enabled,
            'venue' => ['name' => (string) $r->venue_name, 'city' => (string) $r->venue_city],
            'category' => ['id' => (int) $r->category_id, 'name' => (string) $r->category_name],
            'occupancy' => ['total_seats' => $total, 'sold_seats' => $sold, 'occupancy_percent' => $percent],
        ];
    }
}
