<?php
// app/Http/Controllers/Organizer/ListEventTicketsController.php

declare(strict_types=1);

namespace App\Http\Controllers\Organizer;

use App\Http\Requests\Organizer\ListOrganizerEventTicketsRequest;
use App\Http\Resources\Organizer\OrganizerTicketItemResource;
use App\Models\User;
use App\Services\Organizer\ListOrganizerEventTicketsService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListEventTicketsController
{
    public function __invoke(
        ListOrganizerEventTicketsRequest $request,
        ListOrganizerEventTicketsService $service,
    ): AnonymousResourceCollection {
        /** @var User $actor */
        $actor = $request->user();
        $paginator = $service->execute($request->eventId(), $request->perPage(), $actor);

        return OrganizerTicketItemResource::collection($paginator);
    }
}
