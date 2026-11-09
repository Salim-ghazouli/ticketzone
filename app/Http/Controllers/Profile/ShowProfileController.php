<?php
// app/Http/Controllers/Profile/ShowProfileController.php

declare(strict_types=1);

namespace App\Http\Controllers\Profile;

use App\Http\Requests\Profile\ShowProfileRequest;
use App\Http\Resources\Profile\ProfileResource;
use App\Services\Profile\GetProfileService;

final readonly class ShowProfileController
{
    public function __invoke(
        ShowProfileRequest $request,
        GetProfileService $service,
    ): ProfileResource {
        $user = $service->execute($request->authenticatedUserId());

        return new ProfileResource($user);
    }
}
