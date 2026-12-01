<?php

declare(strict_types=1);

namespace App\Http\Controllers\Resale;

use App\Http\Requests\Resale\ListEventResaleListingsRequest;
use App\Http\Resources\Resale\PublicResaleListingResource;
use App\Services\Resale\ListEventResaleListingsService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListEventResaleListingsController
{
    public function __invoke(
        ListEventResaleListingsRequest $request,
        ListEventResaleListingsService $service,
    ): AnonymousResourceCollection {
        return PublicResaleListingResource::collection(
            $service->execute($request->eventId(), $request->tierId(), $request->perPage()),
        );
    }
}
