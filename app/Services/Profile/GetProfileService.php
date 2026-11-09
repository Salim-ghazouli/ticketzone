<?php
// app/Services/Profile/GetProfileService.php

declare(strict_types=1);

namespace App\Services\Profile;

use App\Exceptions\Domain\AccountSuspendedException;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;

final readonly class GetProfileService
{
    public function __construct(
        private UserRepositoryInterface $users,
    ) {}

    public function execute(int $authenticatedUserId): User
    {
        $user = $this->users->findProfileById($authenticatedUserId);

        if ($user === null || $user->isSuspended()) {
            throw AccountSuspendedException::create();
        }

        return $user;
    }
}
