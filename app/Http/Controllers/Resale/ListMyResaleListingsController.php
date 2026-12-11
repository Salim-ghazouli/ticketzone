<?php

declare(strict_types=1);

namespace App\Http\Controllers\Resale;

use App\Http\Resources\Resale\MyResaleListingResource;
use App\Models\User;
use App\Services\Resale\ListMyResaleListingsService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListMyResaleListingsController
{
    public function __invoke(
        Request $request,
        ListMyResaleListingsService $service,
    ): AnonymousResourceCollection {
        /** @var User $user */
        $user = $request->user();
        $perPage = min(50, max(1, (int) $request->query('per_page', '15')));

        return MyResaleListingResource::collection($service->execute($user->id, $perPage));
    }
}
