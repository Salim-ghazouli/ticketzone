<?php
// app/Http/Controllers/Organizer/EventDashboardController.php

declare(strict_types=1);

namespace App\Http\Controllers\Organizer;

use App\Http\Requests\Organizer\OrganizerEventDashboardRequest;
use App\Http\Resources\Organizer\OrganizerDashboardResource;
use App\Models\User;
use App\Services\Organizer\GetOrganizerDashboardService;

final readonly class EventDashboardController
{
    public function __invoke(
        OrganizerEventDashboardRequest $request,
        GetOrganizerDashboardService $service,
    ): OrganizerDashboardResource {
        /** @var User $actor */
        $actor = $request->user();
        $dashboard = $service->execute($request->eventId(), $actor);

        return new OrganizerDashboardResource($dashboard);
    }
}
