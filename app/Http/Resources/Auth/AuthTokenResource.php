<?php
// app/Http/Resources/Auth/AuthTokenResource.php

declare(strict_types=1);

namespace App\Http\Resources\Auth;

use App\DTOs\Auth\AuthenticatedSessionData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property AuthenticatedSessionData $resource
 */
final class AuthTokenResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'token_type' => 'Bearer',
            'access_token' => $this->resource->accessToken,
            'expires_at' => $this->resource->expiresAt->toIso8601String(),
            'user' => new UserResource($this->resource->user),
        ];
    }
}
