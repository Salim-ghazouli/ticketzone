<?php

declare(strict_types=1);

namespace App\Http\Controllers\Booking;

use App\Http\Requests\Booking\SuggestBestSeatsRequest;
use App\Http\Resources\Booking\SuggestedSeatsResource;
use App\Services\Booking\SuggestBestSeatsService;

final readonly class SuggestBestSeatsController
{
    public function __invoke(
        SuggestBestSeatsRequest $request,
        SuggestBestSeatsService $service,
    ): SuggestedSeatsResource {
        return new SuggestedSeatsResource($service->execute($request->toDto()));
    }
}
