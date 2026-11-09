<?php
// app/Http/Resources/Profile/ProfileResource.php

declare(strict_types=1);

namespace App\Http\Resources\Profile;

use App\DTOs\Profile\UserPreferencesData;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
final class ProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $prefs = UserPreferencesData::fromNullableArray($this->preferences_json);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'phone_verified' => $this->isPhoneVerified(),
            'role' => $this->role->value,
            'status' => $this->status->value,
            'preferences_schema_version' => $this->preferences_schema_version,
            'preferences' => $prefs?->toArray(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
