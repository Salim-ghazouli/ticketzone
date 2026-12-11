<?php

declare(strict_types=1);

namespace App\Http\Resources\Waitlist;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class MyWaitlistEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var object $r */
        $r = $this->resource;

        return [
            'waitlist_entry_id' => (int) $r->waitlist_entry_id,
            'status' => (string) $r->status,
            'event' => [
                'id' => (int) $r->event_id,
                'title' => (string) $r->event_title,
                'starts_at' => (string) $r->event_starts_at,
            ],
            'tier' => [
                'id' => (int) $r->tier_id,
                'name' => (string) $r->tier_name,
                'currency' => (string) $r->currency,
                'price' => (string) $r->tier_price,
            ],
            'offered_listing_id' => $r->offered_listing_id !== null ? (int) $r->offered_listing_id : null,
            'offered_asking_price' => $r->offered_asking_price !== null ? (string) $r->offered_asking_price : null,
            'offer_expires_at' => $r->offer_expires_at !== null ? (string) $r->offer_expires_at : null,
            'created_at' => (string) $r->created_at,
        ];
    }
}
