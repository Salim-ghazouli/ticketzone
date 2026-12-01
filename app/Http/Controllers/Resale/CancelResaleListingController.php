<?php

declare(strict_types=1);

namespace App\Http\Controllers\Resale;

use App\Http\Resources\Common\MessageResource;
use App\Models\User;
use App\Services\Resale\CancelResaleListingService;
use Illuminate\Http\Request;

final readonly class CancelResaleListingController
{
    public function __invoke(
        Request $request,
        int $listingId,
        CancelResaleListingService $service,
    ): MessageResource {
        /** @var User $user */
        $user = $request->user();
        $service->execute($listingId, (int) $user->id, $request->ip());

        return new MessageResource('Resale listing cancelled and ticket restored.');
    }
}
