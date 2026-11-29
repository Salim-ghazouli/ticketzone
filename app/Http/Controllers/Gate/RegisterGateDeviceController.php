<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gate;

use App\Http\Requests\Gate\RegisterGateDeviceRequest;
use App\Http\Resources\Gate\RegisteredGateDeviceResource;
use App\Services\Gate\RegisterGateDeviceService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class RegisterGateDeviceController
{
    public function __invoke(
        RegisterGateDeviceRequest $request,
        RegisterGateDeviceService $service,
    ): JsonResponse {
        $result = $service->execute($request->toDto());

        return (new RegisteredGateDeviceResource($result))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
