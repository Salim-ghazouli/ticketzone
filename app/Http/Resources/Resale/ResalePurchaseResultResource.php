<?php

declare(strict_types=1);

namespace App\Http\Resources\Resale;

use App\DTOs\Resale\ResalePurchaseResultData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property ResalePurchaseResultData $resource
 */
final class ResalePurchaseResultResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ticket = $this->resource->ticket;

        return [
            'order' => [
                'order_id' => $this->resource->order->id,
                'order_type' => $this->resource->order->order_type->value,
                'status' => $this->resource->order->status->value,
                'currency' => $this->resource->order->currency,
                'total_amount' => (string) $this->resource->order->total_amount,
                'platform_fee' => (string) $this->resource->order->platform_fee,
            ],
            'ticket' => [
                'ticket_id' => $ticket->id,
                'owner_user_id' => $ticket->owner_user_id,
                'version' => $ticket->version,
                'status' => $ticket->status->value,
                'assigned_gate' => $ticket->assigned_gate,
                'qr_payload' => $ticket->canonicalQrPayload(),
                'qr_signature' => $ticket->qr_signature,
                'kid' => $ticket->kid,
            ],
        ];
    }
}
