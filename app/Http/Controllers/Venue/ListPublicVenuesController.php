<?php

declare(strict_types=1);

namespace App\Http\Controllers\Venue;

use App\Http\Requests\Venue\ListPublicVenuesRequest;
use App\Http\Resources\Venue\PublicVenueResource;
use App\Services\Venue\ListPublicVenuesService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListPublicVenuesController
{
    public function __invoke(
        ListPublicVenuesRequest $request,
        ListPublicVenuesService $service,
    ): AnonymousResourceCollection {
        return PublicVenueResource::collection(
            $service->execute($request->city(), $request->search(), $request->perPage()),
        );
    }
}
