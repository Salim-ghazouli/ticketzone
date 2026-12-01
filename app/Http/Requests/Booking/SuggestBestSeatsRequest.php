<?php

declare(strict_types=1);

namespace App\Http\Requests\Booking;

use App\DTOs\Booking\SuggestBestSeatsData;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class SuggestBestSeatsRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $viewer */
        $viewer = $this->user('sanctum');

        return Gate::forUser($viewer)->allows('viewAny', Event::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $maxCount = (int) config('ticketzone.booking.max_suggest_seats', 10);

        return [
            'tier_id' => ['required', 'integer', 'min:1'],
            'seat_count' => ['required', 'integer', 'min:1', 'max:' . $maxCount],
        ];
    }

    public function toDto(): SuggestBestSeatsData
    {
        /** @var array{tier_id: int|string, seat_count: int|string} $v */
        $v = $this->validated();

        return new SuggestBestSeatsData(
            eventId: (int) $this->route('eventId'),
            tierId: (int) $v['tier_id'],
            seatCount: (int) $v['seat_count'],
        );
    }
}
