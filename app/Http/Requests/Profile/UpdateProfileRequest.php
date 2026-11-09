<?php
// app/Http/Requests/Profile/UpdateProfileRequest.php

declare(strict_types=1);

namespace App\Http\Requests\Profile;

use App\DTOs\Profile\UpdateProfileData;
use App\DTOs\Profile\UserPreferencesData;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('updateSelf', $user);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:120'],
            'phone' => ['prohibited'],
            'role' => ['prohibited'],
            'preferences' => ['sometimes', 'nullable', 'array'],
            'preferences.favorite_category_ids' => ['sometimes', 'array', 'max:10'],
            'preferences.favorite_category_ids.*' => ['integer', 'distinct', 'exists:categories,id'],
            'preferences.preferred_city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'preferences.max_ticket_price' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
        ];
    }

    public function toDto(): UpdateProfileData
    {
        /** @var array{name?: string, preferences?: array<string, mixed>|null} $validated */
        $validated = $this->validated();
        /** @var User $user */
        $user = $this->user();
        $hasPrefs = array_key_exists('preferences', $validated);

        return new UpdateProfileData(
            authenticatedUserId: (int) $user->id,
            name: isset($validated['name']) ? trim($validated['name']) : null,
            hasPreferencesKey: $hasPrefs,
            preferences: $hasPrefs ? UserPreferencesData::fromNullableArray($validated['preferences']) : null,
            ipAddress: $this->ip(),
        );
    }
}
