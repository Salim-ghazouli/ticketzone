<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gate;

use App\Http\Resources\Gate\EventGateStaffResource;
use App\Models\User;
use App\Services\Gate\ListEventGateStaffService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListEventGateStaffController
{
    public function __invoke(
        Request $request,
        int $eventId,
        ListEventGateStaffService $service,
    ): AnonymousResourceCollection {
        /** @var User $actor */
        $actor = $request->user();

        return EventGateStaffResource::collection($service->execute($eventId, $actor));
    }
}
