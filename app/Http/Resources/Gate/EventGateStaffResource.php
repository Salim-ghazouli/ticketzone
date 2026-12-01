<?php

declare(strict_types=1);

namespace App\Http\Resources\Gate;

use App\Models\EventGateStaff;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EventGateStaff
 */
final class EventGateStaffResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'assignment_id' => $this->id,
            'event_id' => $this->event_id,
            'staff_user_id' => $this->staff_user_id,
            'assigned_gate' => $this->assigned_gate,
            'staff' => $this->relationLoaded('staffUser') && $this->staffUser !== null ? [
                'id' => $this->staffUser->id,
                'name' => $this->staffUser->name,
                'phone' => $this->staffUser->phone,
            ] : null,
            'assigned_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
