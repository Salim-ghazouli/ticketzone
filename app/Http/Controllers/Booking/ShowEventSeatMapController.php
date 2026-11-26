<?php

declare(strict_types=1);

namespace App\Http\Controllers\Booking;

use App\Http\Requests\Booking\ShowEventSeatMapRequest;
use App\Http\Resources\Booking\EventSeatMapResource;
use App\Services\Booking\GetEventSeatMapService;

final readonly class ShowEventSeatMapController
{
    public function __invoke(
        ShowEventSeatMapRequest $request,
        GetEventSeatMapService $service,
    ): EventSeatMapResource {
        $seatMap = $service->execute($request->eventId(), $request->viewerUserId());

        return new EventSeatMapResource($seatMap);
    }
}
