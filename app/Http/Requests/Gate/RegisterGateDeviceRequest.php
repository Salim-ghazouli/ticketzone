<?php

declare(strict_types=1);

namespace App\Http\Requests\Gate;

use App\DTOs\Gate\RegisterGateDeviceData;
use App\Models\GateDevice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final class RegisterGateDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('operate', GateDevice::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'event_id' => ['required', 'integer', 'min:1'],
            'assigned_gate' => ['sometimes', 'nullable', 'string', 'min:1', 'max:40'],
            'device_timestamp' => ['required', 'date'],
        ];
    }

    public function toDto(): RegisterGateDeviceData
    {
        /** @var array{event_id: int|string, assigned_gate?: string|null, device_timestamp: string} $v */
        $v = $this->validated();
        /** @var User $user */
        $user = $this->user();

        $gate = isset($v['assigned_gate']) && trim($v['assigned_gate']) !== ''
            ? trim($v['assigned_gate'])
            : null;

        return new RegisterGateDeviceData(
            eventId: (int) $v['event_id'],
            staffUserId: (int) $user->id,
            actorRole: $user->role,
            assignedGate: $gate,
            deviceTimestamp: CarbonImmutable::parse($v['device_timestamp'])->utc(),
            ipAddress: $this->ip(),
        );
    }
}
