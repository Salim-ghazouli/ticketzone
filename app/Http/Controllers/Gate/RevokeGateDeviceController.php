<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gate;

use App\Http\Resources\Common\MessageResource;
use App\Models\User;
use App\Services\Gate\RevokeGateDeviceService;
use Illuminate\Http\Request;

final readonly class RevokeGateDeviceController
{
    public function __invoke(
        Request $request,
        int $deviceId,
        RevokeGateDeviceService $service,
    ): MessageResource {
        /** @var User $actor */
        $actor = $request->user();
        $service->execute($deviceId, $actor, $request->ip());

        return new MessageResource('Gate device revoked successfully.');
    }
}
