<?php
// app/Services/Organizer/ListOrganizerEventTicketsService.php

declare(strict_types=1);

namespace App\Services\Organizer;

use App\Exceptions\Domain\EventNotFoundException;
use App\Models\User;
use App\Repositories\Contracts\OrganizerEventRepositoryInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

final readonly class ListOrganizerEventTicketsService
{
    public function __construct(
        private OrganizerEventRepositoryInterface $events,
    ) {}

    /**
     * @return LengthAwarePaginator<int, object>
     */
    public function execute(int $eventId, int $perPage, User $actor): LengthAwarePaginator
    {
        $event = $this->events->findEventWithTiers($eventId);

        if ($event === null) {
            throw EventNotFoundException::forId($eventId);
        }

        if (! Gate::forUser($actor)->allows('manage', $event)) {
            throw new AuthorizationException('You do not own this event.');
        }

        return $this->events->paginateIssuedTickets($event->id, $perPage);
    }
}
