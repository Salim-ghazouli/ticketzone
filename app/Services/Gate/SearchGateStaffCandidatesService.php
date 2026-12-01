<?php

declare(strict_types=1);

namespace App\Services\Gate;

use App\Enums\UserRole;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\Event;
use App\Models\User;
use App\Repositories\Contracts\EventGateStaffRepositoryInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class SearchGateStaffCandidatesService
{
    public function __construct(
        private EventGateStaffRepositoryInterface $assignments,
    ) {}

    /**
     * @return array{paginator: LengthAwarePaginator<int, User>, assigned_ids: array<int, bool>}
     */
    public function execute(int $eventId, ?string $search, int $perPage, User $actor): array
    {
        $event = Event::query()
            ->select(['id', 'organizer_user_id'])
            ->where('id', $eventId)
            ->first();

        if ($event === null) {
            throw EventNotFoundException::forId($eventId);
        }

        if ($actor->role !== UserRole::Admin && $event->organizer_user_id !== $actor->id) {
            throw new AuthorizationException('You are not authorized to search gate staff for this event.');
        }

        $paginator = $this->assignments->searchActiveGateStaffUsers($search, $perPage);
        $assignedIds = array_fill_keys($this->assignments->findAssignedStaffIdsForEvent($eventId), true);

        return [
            'paginator' => $paginator,
            'assigned_ids' => $assignedIds,
        ];
    }
}

