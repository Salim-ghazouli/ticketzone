<?php
// app/DTOs/Auth/AuthenticatedSessionData.php

declare(strict_types=1);

namespace App\DTOs\Auth;

use App\Models\User;
use Carbon\CarbonImmutable;

final readonly class AuthenticatedSessionData
{
    public function __construct(
        public User $user,
        public string $accessToken,
        public CarbonImmutable $expiresAt,
    ) {}
}
