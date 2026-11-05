<?php
// app/Http/Controllers/Auth/ResendPhoneOtpController.php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Requests\Auth\ResendOtpRequest;
use App\Http\Resources\Common\MessageResource;
use App\Services\Auth\ResendPhoneOtpService;

final readonly class ResendPhoneOtpController
{
    public function __invoke(
        ResendOtpRequest $request,
        ResendPhoneOtpService $service,
    ): MessageResource {
        $service->execute($request->toDto());

        return new MessageResource('If an unverified account exists, a new verification code has been sent.');
    }
}
