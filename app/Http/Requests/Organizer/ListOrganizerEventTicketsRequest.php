<?php
// app/Http/Requests/Organizer/ListOrganizerEventTicketsRequest.php

declare(strict_types=1);

namespace App\Http\Requests\Organizer;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class ListOrganizerEventTicketsRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('create', Event::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $max = (int) config('ticketzone.organizer.max_tickets_per_page', 100);

        return [
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . $max],
        ];
    }

    public function eventId(): int
    {
        return (int) $this->route('eventId');
    }

    public function perPage(): int
    {
        /** @var array{per_page?: int|string} $v */
        $v = $this->validated();

        return isset($v['per_page'])
            ? (int) $v['per_page']
            : (int) config('ticketzone.organizer.default_tickets_per_page', 20);
    }
}
