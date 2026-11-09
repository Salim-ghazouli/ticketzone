<?php
// app/Http/Resources/Catalog/EventSummaryResource.php

declare(strict_types=1);

namespace App\Http\Resources\Catalog;

use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Event
 */
final class EventSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'status' => $this->status->value,
            'starts_at' => $this->starts_at->toIso8601String(),
            'doors_open_at' => $this->doors_open_at->toIso8601String(),
            'category' => [
                'id' => (int) $this->getAttribute('category_id'),
                'name' => (string) $this->getAttribute('category_name'),
                'slug' => (string) $this->getAttribute('category_slug'),
            ],
            'venue' => [
                'name' => (string) $this->getAttribute('venue_name'),
                'city' => (string) $this->getAttribute('venue_city'),
            ],
            'pricing' => [
                'currency' => $this->getAttribute('currency'),
                'min_price' => $this->getAttribute('min_price') !== null ? (string) $this->getAttribute('min_price') : null,
                'max_price' => $this->getAttribute('max_price') !== null ? (string) $this->getAttribute('max_price') : null,
            ],
            'availability' => [
                'available_seats_count' => (int) $this->getAttribute('available_seats_count'),
                'sold_seats_count' => (int) $this->getAttribute('sold_seats_count'),
            ],
        ];
    }
}
