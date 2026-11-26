<?php

declare(strict_types=1);

namespace App\Http\Resources\Booking;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
final class SeatHoldOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'order_id' => $this->id,
            'event_id' => $this->event_id,
            'order_type' => $this->order_type->value,
            'status' => $this->status->value,
            'currency' => $this->currency,
            'total_amount' => (string) $this->total_amount,
            'platform_fee' => (string) $this->platform_fee,
            'hold_token' => $this->hold_token,
            'expires_at' => $this->expires_at->toIso8601String(),
            'items' => $this->items->map(static fn (OrderItem $item): array => [
                'event_seat_id' => $item->event_seat_id,
                'unit_price' => (string) $item->unit_price,
            ])->values(),
        ];
    }
}
