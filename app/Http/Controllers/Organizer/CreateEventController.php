<?php
// app/Http/Controllers/Organizer/CreateEventController.php

declare(strict_types=1);

namespace App\Http\Controllers\Organizer;

use App\Http\Requests\Organizer\CreateEventRequest;
use App\Http\Resources\Organizer\OrganizerEventResource;
use App\Services\Organizer\CreateEventService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class CreateEventController
{
    public function __invoke(
        CreateEventRequest $request,
        CreateEventService $service,
    ): JsonResponse {
        $event = $service->execute($request->toDto());

        return (new OrganizerEventResource($event))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
