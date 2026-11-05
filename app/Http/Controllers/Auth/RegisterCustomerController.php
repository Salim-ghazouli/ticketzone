<?php
// app/Http/Controllers/Auth/RegisterCustomerController.php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Requests\Auth\RegisterCustomerRequest;
use App\Http\Resources\Auth\RegistrationResource;
use App\Services\Auth\RegisterCustomerService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class RegisterCustomerController
{
    public function __invoke(
        RegisterCustomerRequest $request,
        RegisterCustomerService $service,
    ): JsonResponse {
        $user = $service->execute($request->toDto());

        return (new RegistrationResource($user))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
