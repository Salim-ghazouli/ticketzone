<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organizer;

use App\Http\Requests\Organizer\ToggleEventAntiOrphanRequest;
use App\Models\User;
use App\Services\Organizer\ToggleEventAntiOrphanService;
use Illuminate\Http\JsonResponse;

final readonly class ToggleEventAntiOrphanController
{
    public function __invoke(
        ToggleEventAntiOrphanRequest $request,
        ToggleEventAntiOrphanService $service,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $event = $service->execute($request->toDto(), $actor);

        return response()->json([
            'data' => [
                'event_id' => $event->id,
                'anti_orphan_enabled' => $event->anti_orphan_enabled,
            ],
        ]);
    }
}
