<?php

declare(strict_types=1);

namespace App\Services\Gate;

use App\Enums\UserRole;
use App\Models\User;
use App\Repositories\Contracts\EventGateStaffRepositoryInterface;
use Illuminate\Support\Collection;

final readonly class ListGateStaffEventsService
{
    public function __construct(
        private EventGateStaffRepositoryInterface $assignments,
    ) {
    }

    /**
     * @return Collection<int, object>
     */
    public function execute(User $actor): Collection
    {
        return $this->assignments->listAssignedEventsForStaff(
            staffUserId: $actor->id,
            isAdmin: $actor->role === UserRole::Admin,
        );
    }
}
