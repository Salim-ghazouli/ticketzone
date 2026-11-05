<?php
// app/Http/Controllers/Auth/VerifyPhoneOtpController.php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Requests\Auth\VerifyOtpRequest;
use App\Http\Resources\Auth\AuthTokenResource;
use App\Services\Auth\VerifyPhoneOtpService;

final readonly class VerifyPhoneOtpController
{
    public function __invoke(
        VerifyOtpRequest $request,
        VerifyPhoneOtpService $service,
    ): AuthTokenResource {
        $session = $service->execute($request->toDto());

        return new AuthTokenResource($session);
    }
}
