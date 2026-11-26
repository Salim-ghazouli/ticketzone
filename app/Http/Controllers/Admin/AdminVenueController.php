<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\StoreVenueRequest;
use App\Http\Requests\Admin\UpdateVenueRequest;
use App\Services\Admin\ManageVenueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class AdminVenueController
{
    public function __construct(
        private ManageVenueService $service,
    ) {}

    public function store(StoreVenueRequest $request): JsonResponse
    {
        $venue = $this->service->create(
            adminUserId: (int) $request->user()->id,
            attributes: $request->validated(),
            ipAddress: $request->ip(),
        );

        return response()->json(['data' => $venue], 201);
    }

    public function update(UpdateVenueRequest $request, int $venueId): JsonResponse
    {
        $venue = $this->service->update(
            adminUserId: (int) $request->user()->id,
            venueId: $venueId,
            attributes: $request->validated(),
            ipAddress: $request->ip(),
        );

        return response()->json(['data' => $venue]);
    }

    public function destroy(Request $request, int $venueId): JsonResponse
    {
        $this->service->delete(
            adminUserId: (int) $request->user()->id,
            venueId: $venueId,
            ipAddress: $request->ip(),
        );

        return response()->json(['message' => 'Venue deleted successfully.']);
    }
}
