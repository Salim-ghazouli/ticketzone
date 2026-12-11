<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\EventGateStaff;
use Illuminate\Support\Collection;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
interface EventGateStaffRepositoryInterface
{
    public function findAssignment(int $eventId, int $staffUserId): ?EventGateStaff;

    public function upsertAssignment(
        int $eventId,
        int $staffUserId,
        int $assignedByUserId,
        string $assignedGate,
    ): EventGateStaff;

    public function removeAssignment(int $eventId, int $staffUserId): bool;

    /**
     * @return Collection<int, EventGateStaff>
     */
    public function listForEvent(int $eventId): Collection;

    /**
     * @return LengthAwarePaginator<int, \App\Models\User>
     */
    public function searchActiveGateStaffUsers(?string $search, int $perPage): LengthAwarePaginator;

    /**
     * @return list<int>
     */
    public function findAssignedStaffIdsForEvent(int $eventId): array;
    public function listAssignedEventsForStaff(int $staffUserId, bool $isAdmin): \Illuminate\Support\Collection;
}
