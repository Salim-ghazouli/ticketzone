<?php
// app/Policies/EventPolicy.php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

final class EventPolicy
{
    public function viewAny(?User $user): bool
    {
        return $user === null || ! $user->isSuspended();
    }

    public function view(?User $user, Event $event): bool
    {
        if ($user !== null && $user->isSuspended()) {
            return false;
        }

        return $event->isPubliclyVisible();
    }
}
