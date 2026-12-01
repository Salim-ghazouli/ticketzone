<?php

declare(strict_types=1);

namespace App\Http\Controllers\Waitlist;

use App\Http\Requests\Waitlist\JoinWaitlistRequest;
use App\Http\Resources\Waitlist\WaitlistEntryResource;
use App\Services\Waitlist\JoinWaitlistService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class JoinWaitlistController
{
    public function __invoke(
        JoinWaitlistRequest $request,
        JoinWaitlistService $service,
    ): JsonResponse {
        $entry = $service->execute($request->toDto());

        return (new WaitlistEntryResource($entry))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
