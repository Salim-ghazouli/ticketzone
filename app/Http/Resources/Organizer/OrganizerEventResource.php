<?php
// app/Http/Resources/Organizer/OrganizerEventResource.php

declare(strict_types=1);

namespace App\Http\Resources\Organizer;

use App\Models\Event;
use App\Models\EventTicketTier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Event
 */
final class OrganizerEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'venue_id' => $this->venue_id,
            'venue_layout_id' => $this->venue_layout_id,
            'category_id' => $this->category_id,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status->value,
            'starts_at' => $this->starts_at->toIso8601String(),
            'doors_open_at' => $this->doors_open_at->toIso8601String(),
            'resale_allowed' => $this->resale_allowed,
            'max_resale_markup_ratio' => (string) $this->max_resale_markup_ratio,
            'resale_cutoff_minutes' => $this->resale_cutoff_minutes,
            'max_holds_per_user' => $this->max_holds_per_user,
            'tiers' => $this->ticketTiers->map(static fn(EventTicketTier $t): array => [
                'id' => $t->id,
                'name' => $t->name,
                'currency' => $t->currency,
                'price' => (string) $t->price,
                'max_resale_price' => $t->max_resale_price !== null ? (string) $t->max_resale_price : null,
                'assigned_gate' => $t->assigned_gate,
            ])->values(),
        ];
    }
}
