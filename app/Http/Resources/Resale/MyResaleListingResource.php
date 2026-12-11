<?php

declare(strict_types=1);

namespace App\Http\Resources\Resale;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class MyResaleListingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var object $r */
        $r = $this->resource;

        return [
            'listing_id' => (int) $r->listing_id,
            'ticket_id' => (string) $r->ticket_id,
            'currency' => (string) $r->currency,
            'asking_price' => (string) $r->asking_price,
            'original_price' => (string) $r->original_price,
            'status' => (string) $r->status,
            'lock_expires_at' => $r->lock_expires_at !== null ? (string) $r->lock_expires_at : null,
            'event' => [
                'id' => (int) $r->event_id,
                'title' => (string) $r->event_title,
                'starts_at' => (string) $r->event_starts_at,
            ],
            'seat' => [
                'tier_name' => (string) $r->tier_name,
                'section_code' => (string) $r->section_code,
                'row_label' => (string) $r->row_label,
                'seat_number' => (string) $r->seat_number,
            ],
            'created_at' => (string) $r->created_at,
        ];
    }
}
