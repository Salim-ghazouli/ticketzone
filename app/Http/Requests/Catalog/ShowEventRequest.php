<?php
// app/Http/Requests/Catalog/ShowEventRequest.php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class ShowEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $viewer */
        $viewer = $this->user('sanctum');

        return $viewer === null || ! $viewer->isSuspended();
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
