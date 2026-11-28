<?php

declare(strict_types=1);

namespace App\Http\Resources\Ticket;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CustomerTicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var object $t */
        $t = $this->resource;
        $qrPayload = sprintf('%s|%d|%d|%s', (string) $t->id, (int) $t->version, (int) $t->event_id, (string) $t->kid);

        return [
            'ticket_id' => (string) $t->id,
            'order_id' => (int) $t->current_order_id,
            'version' => (int) $t->version,
            'status' => (string) $t->status,
            'assigned_gate' => (string) $t->assigned_gate,
            'qr' => [
                'payload' => $qrPayload,
                'signature' => (string) $t->qr_signature,
                'kid' => (string) $t->kid,
            ],
            'event' => [
                'id' => (int) $t->event_id,
                'title' => (string) $t->event_title,
                'starts_at' => (string) $t->event_starts_at,
                'doors_open_at' => (string) $t->doors_open_at,
                'venue_name' => (string) $t->venue_name,
                'venue_city' => (string) $t->venue_city,
            ],
            'seat' => [
                'section_code' => (string) $t->section_code,
                'row_label' => (string) $t->row_label,
                'seat_number' => (string) $t->seat_number,
                'tier_name' => (string) $t->tier_name,
                'price' => (string) $t->price,
                'currency' => (string) $t->currency,
            ],
            'used_at' => $t->used_at,
            'issued_at' => (string) $t->created_at,
        ];
    }
}
