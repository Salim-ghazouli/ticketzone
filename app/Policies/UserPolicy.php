<?php
// app/Policies/UserPolicy.php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

final class UserPolicy
{
    public function viewSelf(User $authenticatedUser, User $targetUser): bool
    {
        return $authenticatedUser->id === $targetUser->id;
    }

    public function updateSelf(User $authenticatedUser, User $targetUser): bool
    {
        return $authenticatedUser->id === $targetUser->id && ! $authenticatedUser->isSuspended();
    }
}
