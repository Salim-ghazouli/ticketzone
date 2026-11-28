<?php

declare(strict_types=1);

namespace App\Http\Controllers\Payment;

use App\Http\Requests\Payment\CheckoutOrderRequest;
use App\Http\Resources\Payment\CheckoutResultResource;
use App\Services\Payment\CheckoutOrderService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class CheckoutOrderController
{
    public function __invoke(
        CheckoutOrderRequest $request,
        CheckoutOrderService $service,
    ): JsonResponse {
        $result = $service->execute($request->toDto());
        $status = $result->wasIdempotentReplay ? Response::HTTP_OK : Response::HTTP_CREATED;

        return (new CheckoutResultResource($result))
            ->response()
            ->setStatusCode($status);
    }
}
