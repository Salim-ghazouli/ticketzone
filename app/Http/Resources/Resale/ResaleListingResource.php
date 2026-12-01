<?php

declare(strict_types=1);

namespace App\Http\Resources\Resale;

use App\Models\ResaleListing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ResaleListing
 */
final class ResaleListingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'listing_id' => $this->id,
            'ticket_id' => $this->ticket_id,
            'currency' => $this->currency,
            'asking_price' => (string) $this->asking_price,
            'status' => $this->status->value,
            'lock_expires_at' => $this->lock_expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
