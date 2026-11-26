<?php
// app/Policies/EventPolicy.php (تحديث السياسة بإضافة صلاحيات المنظم)

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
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

    public function create(User $user): bool
    {
        if ($user->isSuspended()) {
            return false;
        }

        return in_array($user->role, [UserRole::Organizer, UserRole::Admin], true);
    }

    public function manage(User $user, Event $event): bool
    {
        if ($user->isSuspended()) {
            return false;
        }

        return $user->role === UserRole::Admin || $event->organizer_user_id === $user->id;
    }
}
