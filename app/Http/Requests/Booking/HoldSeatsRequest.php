<?php

declare(strict_types=1);

namespace App\Http\Requests\Booking;

use App\DTOs\Booking\HoldSeatsData;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class HoldSeatsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $headerKey = $this->header('Idempotency-Key');

        if (is_string($headerKey) && trim($headerKey) !== '') {
            $this->merge(['idempotency_key' => trim($headerKey)]);
        }
    }

    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('create', Order::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'min:8', 'max:100'],
            'event_seat_ids' => ['required', 'array', 'min:1', 'max:20'],
            'event_seat_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }

    public function toDto(): HoldSeatsData
    {
        /** @var array{idempotency_key: string, event_seat_ids: list<int|string>} $v */
        $v = $this->validated();
        /** @var User $user */
        $user = $this->user();

        return new HoldSeatsData(
            eventId: (int) $this->route('eventId'),
            buyerUserId: (int) $user->id,
            eventSeatIds: array_map('intval', $v['event_seat_ids']),
            idempotencyKey: $v['idempotency_key'],
            ipAddress: $this->ip(),
        );
    }
}
