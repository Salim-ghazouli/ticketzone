<?php

declare(strict_types=1);

namespace App\Http\Requests\Organizer;

use App\DTOs\Organizer\ListOrganizerEventsData;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListOrganizerEventsRequest extends FormRequest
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
        return [
            'status' => ['sometimes', 'string', Rule::enum(EventStatus::class)],
            'search' => ['sometimes', 'string', 'min:1', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function toDto(): ListOrganizerEventsData
    {
        /** @var array{status?: string, search?: string, per_page?: int|string} $v */
        $v = $this->validated();

        return new ListOrganizerEventsData(
            status: isset($v['status']) ? EventStatus::from($v['status']) : null,
            search: isset($v['search']) ? trim($v['search']) : null,
            perPage: isset($v['per_page']) ? (int) $v['per_page'] : 15,
        );
    }
}
