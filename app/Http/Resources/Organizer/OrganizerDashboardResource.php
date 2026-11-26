<?php
// app/Http/Resources/Organizer/OrganizerDashboardResource.php

declare(strict_types=1);

namespace App\Http\Resources\Organizer;

use App\DTOs\Organizer\OrganizerDashboardData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property OrganizerDashboardData $resource
 */
final class OrganizerDashboardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'event_id' => $this->resource->event->id,
            'title' => $this->resource->event->title,
            'status' => $this->resource->event->status->value,
            'occupancy' => [
                ...$this->resource->occupancy,
                'occupancy_percent' => $this->resource->occupancyPercent,
            ],
            'financials' => [
                'source' => 'append_only_ledger',
                'currency' => $this->resource->currency,
                'gross_credits' => $this->resource->grossCredits,
                'total_debits' => $this->resource->totalDebits,
                'net_organizer_revenue' => $this->resource->netRevenue,
            ],
            'tiers_breakdown' => $this->resource->tiers,
        ];
    }
}
