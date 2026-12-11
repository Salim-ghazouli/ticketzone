<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gate;

use App\Http\Resources\Gate\GateAssignedEventResource;
use App\Models\User;
use App\Services\Gate\ListGateStaffEventsService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListGateStaffEventsController
{
    public function __invoke(
        Request $request,
        ListGateStaffEventsService $service,
    ): AnonymousResourceCollection {
        /** @var User $actor */
        $actor = $request->user();

        return GateAssignedEventResource::collection($service->execute($actor));
    }
}
