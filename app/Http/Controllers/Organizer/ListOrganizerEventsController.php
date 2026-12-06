<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organizer;

use App\Http\Requests\Organizer\ListOrganizerEventsRequest;
use App\Http\Resources\Organizer\OrganizerEventListItemResource;
use App\Models\User;
use App\Services\Organizer\ListOrganizerEventsService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListOrganizerEventsController
{
    public function __invoke(
        ListOrganizerEventsRequest $request,
        ListOrganizerEventsService $service,
    ): AnonymousResourceCollection {
        /** @var User $actor */
        $actor = $request->user();
        $result = $service->execute($request->toDto(), $actor);

        return OrganizerEventListItemResource::collection($result->events)
            ->additional(['counts' => $result->counts]);
    }
}
