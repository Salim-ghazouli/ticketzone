<?php
// app/DTOs/Profile/UpdateProfileData.php

declare(strict_types=1);

namespace App\DTOs\Profile;

final readonly class UpdateProfileData
{
    public function __construct(
        public int $authenticatedUserId,
        public ?string $name,
        public bool $hasPreferencesKey,
        public ?UserPreferencesData $preferences,
        public ?string $ipAddress,
    ) {}
}
