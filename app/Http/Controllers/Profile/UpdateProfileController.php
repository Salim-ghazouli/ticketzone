<?php
// app/Http/Controllers/Profile/UpdateProfileController.php

declare(strict_types=1);

namespace App\Http\Controllers\Profile;

use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\Profile\ProfileResource;
use App\Services\Profile\UpdateProfileService;

final readonly class UpdateProfileController
{
    public function __invoke(
        UpdateProfileRequest $request,
        UpdateProfileService $service,
    ): ProfileResource {
        $user = $service->execute($request->toDto());

        return new ProfileResource($user);
    }
}
