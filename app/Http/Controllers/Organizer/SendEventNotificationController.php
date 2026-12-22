<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organizer;

use App\Http\Requests\Organizer\SendEventNotificationRequest;
use App\Models\User;
use App\Services\Organizer\SendEventNotificationService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class SendEventNotificationController
{
    public function __invoke(SendEventNotificationRequest $request, SendEventNotificationService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return new JsonResponse(['data' => $service->execute($request->toDto(), $actor)], Response::HTTP_ACCEPTED);
    }
}
