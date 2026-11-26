<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

final class OrderPolicy
{
    public function create(User $user): bool
    {
        return ! $user->isSuspended() && $user->isPhoneVerified();
    }

    public function view(User $user, Order $order): bool
    {
        return ! $user->isSuspended() && $order->buyer_user_id === $user->id;
    }
}
