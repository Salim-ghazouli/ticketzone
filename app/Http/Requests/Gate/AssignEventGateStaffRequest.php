<?php

declare(strict_types=1);

namespace App\Http\Requests\Gate;

use App\DTOs\Gate\AssignEventGateStaffData;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class AssignEventGateStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && ! $user->isSuspended();
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'staff_user_id' => ['required', 'integer', 'min:1'],
            'assigned_gate' => ['required', 'string', 'min:1', 'max:40'],
        ];
    }

    public function toDto(): AssignEventGateStaffData
    {
        /** @var array{staff_user_id: int|string, assigned_gate: string} $v */
        $v = $this->validated();

        return new AssignEventGateStaffData(
            eventId: (int) $this->route('eventId'),
            staffUserId: (int) $v['staff_user_id'],
            assignedGate: trim($v['assigned_gate']),
            ipAddress: $this->ip(),
        );
    }
}
