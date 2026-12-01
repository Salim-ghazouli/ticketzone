<?php

declare(strict_types=1);

namespace App\Http\Resources\Waitlist;

use App\Models\WaitlistEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WaitlistEntry
 */
final class WaitlistEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'waitlist_entry_id' => $this->id,
            'event_id' => $this->event_id,
            'tier_id' => $this->tier_id,
            'status' => $this->status->value,
            'offered_listing_id' => $this->offered_listing_id,
            'offer_expires_at' => $this->offer_expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
