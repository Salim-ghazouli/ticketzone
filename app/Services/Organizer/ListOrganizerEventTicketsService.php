<?php

declare(strict_types=1);

namespace App\Services\Organizer;

use App\DTOs\Organizer\OrganizerTicketsListResult;
use App\Enums\TicketStatus;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\User;
use App\Repositories\Contracts\OrganizerEventRepositoryInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

final readonly class ListOrganizerEventTicketsService
{
    public function __construct(
        private OrganizerEventRepositoryInterface $events,
    ) {
    }

    public function execute(
        int $eventId,
        ?string $search,
        ?TicketStatus $status,
        int $perPage,
        User $actor,
    ): OrganizerTicketsListResult {
        $event = $this->events->findEventWithTiers($eventId);

        if ($event === null) {
            throw EventNotFoundException::forId($eventId);
        }

        if (! Gate::forUser($actor)->allows('manage', $event)) {
            throw new AuthorizationException('You do not own this event.');
        }

        return new OrganizerTicketsListResult(
            tickets: $this->events->paginateIssuedTicketsFiltered($event->id, $search, $status, $perPage),
            summary: $this->events->getIssuedTicketsSummary($event->id),
        );
    }
}
