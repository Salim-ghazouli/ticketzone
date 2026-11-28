<?php

declare(strict_types=1);

namespace App\Services\Ticket;

use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Models\User;
use App\Policies\TicketPolicy;
use App\Repositories\Contracts\TicketRepositoryInterface;
use Illuminate\Auth\Access\AuthorizationException;

final readonly class GetCustomerTicketService
{
    public function __construct(
        private TicketRepositoryInterface $tickets,
        private TicketPolicy $policy,
    ) {
    }

    public function execute(string $ticketId, User $viewer): object
    {
        $ticket = $this->tickets->findDetailById($ticketId);

        if ($ticket === null) {
            throw BusinessRuleViolationException::withCode('TICKET_NOT_FOUND', 'Ticket not found.');
        }

        if (! $this->policy->viewOwned($viewer, (int) $ticket->owner_user_id)) {
            throw new AuthorizationException('You do not own this ticket.');
        }

        return $ticket;
    }
}
