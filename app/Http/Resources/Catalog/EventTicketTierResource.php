<?php
// app/Http/Resources/Catalog/EventTicketTierResource.php

declare(strict_types=1);

namespace App\Http\Resources\Catalog;

use App\Models\EventTicketTier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class EventTicketTierResource extends JsonResource
{
    public function __construct(
        private readonly EventTicketTier $tier,
        private readonly string $eventMarkupRatio,
        private readonly bool $resaleAllowed,
        private readonly int $availableSeatsCount,
    ) {
        parent::__construct($tier);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var numeric-string $basePrice */
        $basePrice = (string) $this->tier->price;
        /** @var numeric-string $markupRatio */
        $markupRatio = $this->eventMarkupRatio;

        $effectiveResaleCap = null;
        if ($this->resaleAllowed) {
            $effectiveResaleCap = $this->tier->max_resale_price !== null
                ? (string) $this->tier->max_resale_price
                : bcmul($basePrice, $markupRatio, 2);
        }

        return [
            'id' => $this->tier->id,
            'name' => $this->tier->name,
            'currency' => $this->tier->currency,
            'price' => $basePrice,
            'effective_max_resale_price' => $effectiveResaleCap,
            'assigned_gate' => $this->tier->assigned_gate,
            'available_seats_count' => $this->availableSeatsCount,
        ];
    }
}
