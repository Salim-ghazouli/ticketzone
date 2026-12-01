<?php

declare(strict_types=1);

namespace App\Services\Gate;

use App\Enums\UserRole;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\Event;
use App\Models\EventGateStaff;
use App\Models\User;
use App\Repositories\Contracts\EventGateStaffRepositoryInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;

final readonly class ListEventGateStaffService
{
    public function __construct(
        private EventGateStaffRepositoryInterface $assignments,
    ) {
    }

    /**
     * @return Collection<int, EventGateStaff>
     */
    public function execute(int $eventId, User $actor): Collection
    {
        $event = Event::query()
            ->select(['id', 'organizer_user_id'])
            ->where('id', $eventId)
            ->first();

        if ($event === null) {
            throw EventNotFoundException::forId($eventId);
        }

        if ($actor->role !== UserRole::Admin && $event->organizer_user_id !== $actor->id) {
            throw new AuthorizationException('You are not authorized to view gate staff for this event.');
        }

        return $this->assignments->listForEvent($eventId);
    }
}
