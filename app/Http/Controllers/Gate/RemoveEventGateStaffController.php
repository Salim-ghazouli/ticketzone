<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gate;

use App\Models\User;
use App\Services\Gate\RemoveEventGateStaffService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class RemoveEventGateStaffController
{
    public function __invoke(
        Request $request,
        int $eventId,
        int $staffUserId,
        RemoveEventGateStaffService $service,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $revokedDevices = $service->execute($eventId, $staffUserId, $actor, $request->ip());

        return response()->json([
            'data' => [
                'message' => 'Gate staff removed from event successfully.',
                'revoked_devices_count' => $revokedDevices,
            ],
        ]);
    }
}
