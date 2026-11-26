<?php
// app/Http/Controllers/Organizer/PublishEventController.php

declare(strict_types=1);

namespace App\Http\Controllers\Organizer;

use App\Http\Requests\Organizer\PublishEventRequest;
use App\Http\Resources\Organizer\OrganizerEventResource;
use App\Models\User;
use App\Services\Organizer\PublishEventService;

final readonly class PublishEventController
{
    public function __invoke(
        PublishEventRequest $request,
        PublishEventService $service,
    ): OrganizerEventResource {
        /** @var User $actor */
        $actor = $request->user();
        $event = $service->execute($request->toDto(), $actor);

        return new OrganizerEventResource($event);
    }
}
