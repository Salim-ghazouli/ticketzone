<?php

declare(strict_types=1);

namespace App\Http\Controllers\Resale;

use App\Http\Requests\Resale\CreateResaleListingRequest;
use App\Http\Resources\Resale\ResaleListingResource;
use App\Services\Resale\CreateResaleListingService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class CreateResaleListingController
{
    public function __invoke(
        CreateResaleListingRequest $request,
        CreateResaleListingService $service,
    ): JsonResponse {
        $listing = $service->execute($request->toDto());

        return (new ResaleListingResource($listing))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
