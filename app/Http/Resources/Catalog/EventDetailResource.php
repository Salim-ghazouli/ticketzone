<?php
// app/Http/Resources/Catalog/EventDetailResource.php

declare(strict_types=1);

namespace App\Http\Resources\Catalog;

use App\DTOs\Catalog\EventDetailData;
use App\Models\EventTicketTier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property EventDetailData $resource
 */
final class EventDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $event = $this->resource->event;
        $counts = $this->resource->availableSeatsByTier;
        $markup = (string) $event->max_resale_markup_ratio;

        $tiers = $event->ticketTiers->map(
            static fn(EventTicketTier $tier): EventTicketTierResource => new EventTicketTierResource(
                tier: $tier,
                eventMarkupRatio: $markup,
                resaleAllowed: $event->resale_allowed,
                availableSeatsCount: $counts[$tier->id] ?? 0,
            )
        );

        return [
            'id' => $event->id,
            'title' => $event->title,
            'description' => $event->description,
            'status' => $event->status->value,
            'starts_at' => $event->starts_at->toIso8601String(),
            'doors_open_at' => $event->doors_open_at->toIso8601String(),
            'max_holds_per_user' => $event->max_holds_per_user,
            'resale_policy' => [
                'resale_allowed' => $event->resale_allowed,
                'max_resale_markup_ratio' => $markup,
                'resale_cutoff_minutes' => $event->resale_cutoff_minutes,
            ],
            'category' => new CategoryResource($event->category),
            'venue' => [
                'id' => $event->venue?->id,
                'name' => $event->venue?->name,
                'city' => $event->venue?->city,
                'total_capacity' => $event->venue?->total_capacity,
            ],
            'ticket_tiers' => $tiers,
        ];
    }
}
