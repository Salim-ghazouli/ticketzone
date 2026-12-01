<?php

declare(strict_types=1);

namespace App\Http\Resources\Booking;

use App\DTOs\Booking\SuggestedSeatsResultData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property SuggestedSeatsResultData $resource
 */
final class SuggestedSeatsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'event_id' => $this->resource->eventId,
            'tier_id' => $this->resource->tierId,
            'section_code' => $this->resource->sectionCode,
            'row_label' => $this->resource->rowLabel,
            'average_quality_score' => $this->resource->averageQualityScore,
            'currency' => $this->resource->currency,
            'total_price' => $this->resource->totalPrice,
            'avoids_orphan_seat' => $this->resource->avoidsOrphanSeat,
            'seats' => $this->resource->seats,
        ];
    }
}
