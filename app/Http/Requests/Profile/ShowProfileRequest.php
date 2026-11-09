<?php
// app/Http/Requests/Profile/ShowProfileRequest.php

declare(strict_types=1);

namespace App\Http\Requests\Profile;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class ShowProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('viewSelf', $user);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function authenticatedUserId(): int
    {
        /** @var User $user */
        $user = $this->user();

        return (int) $user->id;
    }
}
