<?php

declare(strict_types=1);

namespace App\Http\Controllers\Booking;

use App\Http\Requests\Booking\HoldSeatsRequest;
use App\Http\Resources\Booking\SeatHoldOrderResource;
use App\Services\Booking\HoldSeatsService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class HoldSeatsController
{
    public function __invoke(
        HoldSeatsRequest $request,
        HoldSeatsService $service,
    ): JsonResponse {
        $result = $service->execute($request->toDto());
        $status = $result->wasIdempotentReplay ? Response::HTTP_OK : Response::HTTP_CREATED;

        return (new SeatHoldOrderResource($result->order))
            ->response()
            ->setStatusCode($status);
    }
}
