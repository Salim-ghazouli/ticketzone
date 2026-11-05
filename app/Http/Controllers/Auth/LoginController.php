<?php
// app/Http/Controllers/Auth/LoginController.php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\Auth\AuthTokenResource;
use App\Services\Auth\LoginUserService;

final readonly class LoginController
{
    public function __invoke(
        LoginRequest $request,
        LoginUserService $service,
    ): AuthTokenResource {
        $session = $service->execute($request->toDto());

        return new AuthTokenResource($session);
    }
}
