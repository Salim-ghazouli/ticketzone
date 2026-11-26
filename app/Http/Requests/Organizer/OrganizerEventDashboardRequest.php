<?php
// app/Http/Requests/Organizer/OrganizerEventDashboardRequest.php

declare(strict_types=1);

namespace App\Http\Requests\Organizer;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class OrganizerEventDashboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('create', Event::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function eventId(): int
    {
        return (int) $this->route('eventId');
    }
}
