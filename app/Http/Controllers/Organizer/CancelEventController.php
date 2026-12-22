<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organizer;

use App\Http\Requests\Organizer\CancelEventRequest;
use App\Models\User;
use App\Services\Organizer\CancelEventService;
use Illuminate\Http\JsonResponse;

final readonly class CancelEventController
{
    public function __invoke(int $eventId, CancelEventRequest $request, CancelEventService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return new JsonResponse([
            'data' => $service->execute($eventId, $request->reason(), $actor, $request->ip()),
        ]);
    }
}
