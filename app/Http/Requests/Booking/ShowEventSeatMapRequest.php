<?php

declare(strict_types=1);

namespace App\Http\Requests\Booking;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ShowEventSeatMapRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $viewer */
        $viewer = $this->user('sanctum');

        return Gate::forUser($viewer)->allows('viewAny', Event::class);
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

    public function viewerUserId(): ?int
    {
        /** @var User|null $viewer */
        $viewer = $this->user('sanctum');

        return $viewer !== null ? (int) $viewer->id : null;
    }
}
