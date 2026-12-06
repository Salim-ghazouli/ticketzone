<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organizer;

use App\Http\Requests\Organizer\UpdateEventSettingsRequest;
use App\Http\Resources\Organizer\OrganizerEventResource;
use App\Models\User;
use App\Services\Organizer\UpdateEventSettingsService;

final readonly class UpdateEventSettingsController
{
    public function __invoke(
        UpdateEventSettingsRequest $request,
        UpdateEventSettingsService $service,
    ): OrganizerEventResource {
        /** @var User $actor */
        $actor = $request->user();

        return new OrganizerEventResource($service->execute($request->toDto(), $actor));
    }
}
