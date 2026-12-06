<?php

declare(strict_types=1);

namespace App\Http\Requests\Organizer;

use App\Enums\TicketStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListOrganizerEventTicketsRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('create', Event::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $max = (int) config('ticketzone.organizer.max_tickets_per_page', 100);

        return [
            'search' => ['sometimes', 'string', 'min:1', 'max:100'],
            'status' => ['sometimes', 'string', Rule::enum(TicketStatus::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . $max],
        ];
    }

    public function eventId(): int
    {
        return (int) $this->route('eventId');
    }

    public function search(): ?string
    {
        /** @var array{search?: string} $v */
        $v = $this->validated();

        return isset($v['search']) ? trim($v['search']) : null;
    }

    public function status(): ?TicketStatus
    {
        /** @var array{status?: string} $v */
        $v = $this->validated();

        return isset($v['status']) ? TicketStatus::from($v['status']) : null;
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
