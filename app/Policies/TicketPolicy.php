<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

final class TicketPolicy
{
    public function viewOwned(User $user, int $ticketOwnerUserId): bool
    {
        return ! $user->isSuspended() && $user->id === $ticketOwnerUserId;
    }
}
