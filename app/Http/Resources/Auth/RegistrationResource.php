<?php
// app/Http/Resources/Auth/RegistrationResource.php

declare(strict_types=1);

namespace App\Http\Resources\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
final class RegistrationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'message' => 'Registration initiated. Please verify the OTP sent to your phone.',
            'verification_required' => true,
            'user' => new UserResource($this->resource),
        ];
    }
}
