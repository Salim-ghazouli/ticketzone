<?php

declare(strict_types=1);

namespace App\Http\Controllers\Venue;

use App\Http\Resources\Common\MessageResource;
use App\Models\User;
use App\Services\Venue\DeleteVenueLayoutService;
use Illuminate\Http\Request;

final readonly class DeleteVenueLayoutController
{
    public function __invoke(
        Request $request,
        int $layoutId,
        DeleteVenueLayoutService $service,
    ): MessageResource {
        /** @var User $actor */
        $actor = $request->user();
        $service->execute($layoutId, $actor->id, $request->ip());

        return new MessageResource('Venue layout deleted successfully.');
    }
}
