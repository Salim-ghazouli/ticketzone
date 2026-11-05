<?php
// app/Http/Controllers/Auth/LogoutController.php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Resources\Common\MessageResource;
use App\Models\User;
use App\Services\Auth\LogoutUserService;
use Illuminate\Http\Request;

final readonly class LogoutController
{
    public function __invoke(
        Request $request,
        LogoutUserService $service,
    ): MessageResource {
        /** @var User $user */
        $user = $request->user();
        $service->execute($user);

        return new MessageResource('Signed out successfully.');
    }
}
