<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

final class ResaleListingPolicy
{
    public function participate(User $user): bool
    {
        return ! $user->isSuspended() && $user->isPhoneVerified();
    }
}
