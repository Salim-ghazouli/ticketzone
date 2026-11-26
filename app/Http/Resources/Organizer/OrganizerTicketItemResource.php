<?php
// app/Http/Resources/Organizer/OrganizerTicketItemResource.php

declare(strict_types=1);

namespace App\Http\Resources\Organizer;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class OrganizerTicketItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var object{id: string, version: int, status: string, assigned_gate: string, used_at: ?string, created_at: string, section_code: string, row_label: string, seat_number: string, tier_name: string, price: string, currency: string, owner_name: string} $row */
        $row = $this->resource;

        return [
            'ticket_id' => $row->id,
            'version' => (int) $row->version,
            'status' => $row->status,
            'assigned_gate' => $row->assigned_gate,
            'seat' => [
                'section_code' => $row->section_code,
                'row_label' => $row->row_label,
                'seat_number' => $row->seat_number,
            ],
            'tier_name' => $row->tier_name,
            'price' => (string) $row->price,
            'currency' => $row->currency,
            'owner_name' => $row->owner_name,
            'used_at' => $row->used_at,
            'issued_at' => $row->created_at,
        ];
    }
}
