<?php

declare(strict_types=1);

namespace App\Services\Organizer;

use App\DTOs\Organizer\ListOrganizerEventsData;
use App\DTOs\Organizer\OrganizerEventsListResult;
use App\Enums\UserRole;
use App\Models\User;
use App\Repositories\Contracts\OrganizerEventRepositoryInterface;

final readonly class ListOrganizerEventsService
{
    public function __construct(
        private OrganizerEventRepositoryInterface $events,
    ) {
    }

    public function execute(ListOrganizerEventsData $data, User $actor): OrganizerEventsListResult
    {
        $scopedOrganizerId = $actor->role === UserRole::Admin ? null : $actor->id;

        $paginator = $this->events->paginateOrganizerEvents(
            organizerUserId: $scopedOrganizerId,
            status: $data->status,
            search: $data->search,
            perPage: $data->perPage,
        );

        $counts = $this->events->countOrganizerEventsByStatus($scopedOrganizerId);

        return new OrganizerEventsListResult($paginator, $counts);
    }
}
