<?php

declare(strict_types=1);

namespace App\DTOs\Admin;

use App\Enums\UserRole;

final readonly class UpdateUserRoleData
{
    public function __construct(
        public int $adminUserId,
        public int $targetUserId,
        public UserRole $newRole,
        public ?string $ipAddress,
    ) {}
}
