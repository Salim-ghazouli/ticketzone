<?php

declare(strict_types=1);

namespace App\Services\Ticket;

use App\Repositories\Contracts\TicketRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ListCustomerTicketsService
{
    public function __construct(
        private TicketRepositoryInterface $tickets,
    ) {
    }

    /**
     * @return LengthAwarePaginator<int, object>
     */
    public function execute(int $ownerUserId, int $perPage): LengthAwarePaginator
    {
        return $this->tickets->paginateForOwner($ownerUserId, $perPage);
    }
}
