<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gate;

use App\Http\Requests\Gate\AssignEventGateStaffRequest;
use App\Http\Resources\Gate\EventGateStaffResource;
use App\Models\User;
use App\Services\Gate\AssignEventGateStaffService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class AssignEventGateStaffController
{
    public function __invoke(
        AssignEventGateStaffRequest $request,
        AssignEventGateStaffService $service,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $assignment = $service->execute($request->toDto(), $actor);

        return (new EventGateStaffResource($assignment))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
