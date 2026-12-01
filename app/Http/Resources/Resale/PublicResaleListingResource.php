<?php

declare(strict_types=1);

namespace App\Http\Resources\Resale;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PublicResaleListingResource extends JsonResource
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
            'tier_id' => (int) $r->tier_id,
            'tier_name' => (string) $r->tier_name,
            'seat' => [
                'section_code' => (string) $r->section_code,
                'row_label' => (string) $r->row_label,
                'seat_number' => (string) $r->seat_number,
            ],
            'listed_at' => (string) $r->created_at,
        ];
    }
}
