<?php

declare(strict_types=1);

namespace App\Http\Controllers\Waitlist;

use App\Http\Resources\Waitlist\MyWaitlistEntryResource;
use App\Models\User;
use App\Services\Waitlist\ListMyWaitlistService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListMyWaitlistController
{
    public function __invoke(
        Request $request,
        ListMyWaitlistService $service,
    ): AnonymousResourceCollection {
        /** @var User $user */
        $user = $request->user();
        $perPage = min(50, max(1, (int) $request->query('per_page', '15')));

        return MyWaitlistEntryResource::collection($service->execute($user->id, $perPage));
    }
}
