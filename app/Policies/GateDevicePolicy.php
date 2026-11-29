<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\GateDevice;
use App\Models\User;

final class GateDevicePolicy
{
    public function operate(User $user): bool
    {
        if ($user->isSuspended()) {
            return false;
        }

        return in_array($user->role, [UserRole::GateStaff, UserRole::Admin], true);
    }

    public function revoke(User $user, GateDevice $device): bool
    {
        if ($user->isSuspended()) {
            return false;
        }

        return $user->role === UserRole::Admin || $device->staff_user_id === $user->id;
    }
}
