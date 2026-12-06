<?php

declare(strict_types=1);

namespace App\Http\Controllers\Venue;

use App\Http\Requests\Venue\CreateVenueLayoutRequest;
use App\Http\Resources\Venue\VenueLayoutSummaryResource;
use App\Services\Venue\CreateVenueLayoutService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class CreateVenueLayoutController
{
    public function __invoke(
        CreateVenueLayoutRequest $request,
        CreateVenueLayoutService $service,
    ): JsonResponse {
        $dto = $request->toDto();
        $layout = $service->execute($dto);
        $sections = array_values(array_unique(array_map(static fn ($s): string => $s->sectionCode, $dto->seats)));

        $summaryObject = (object) [
            'id' => $layout->id,
            'venue_id' => $layout->venue_id,
            'version' => $layout->version,
            'schema_version' => $layout->schema_version,
            'is_active' => $layout->is_active,
            'seats_count' => count($dto->seats),
            'section_codes' => implode(',', $sections),
            'layout_schema_json' => $layout->layout_schema_json,
            'created_at' => $layout->created_at?->toIso8601String(),
        ];

        return (new VenueLayoutSummaryResource($summaryObject))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
