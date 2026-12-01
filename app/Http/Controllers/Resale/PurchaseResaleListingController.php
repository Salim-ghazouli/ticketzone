<?php

declare(strict_types=1);

namespace App\Http\Controllers\Resale;

use App\Http\Requests\Resale\PurchaseResaleListingRequest;
use App\Http\Resources\Resale\ResalePurchaseResultResource;
use App\Services\Resale\PurchaseResaleListingService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class PurchaseResaleListingController
{
    public function __invoke(
        PurchaseResaleListingRequest $request,
        PurchaseResaleListingService $service,
    ): JsonResponse {
        $result = $service->execute($request->toDto());
        $status = $result->wasIdempotentReplay ? Response::HTTP_OK : Response::HTTP_CREATED;

        return (new ResalePurchaseResultResource($result))
            ->response()
            ->setStatusCode($status);
    }
}
