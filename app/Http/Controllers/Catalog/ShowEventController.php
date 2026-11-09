<?php
// app/Http/Controllers/Catalog/ShowEventController.php

declare(strict_types=1);

namespace App\Http\Controllers\Catalog;

use App\Http\Requests\Catalog\ShowEventRequest;
use App\Http\Resources\Catalog\EventDetailResource;
use App\Models\User;
use App\Services\Catalog\GetPublicEventDetailService;

final readonly class ShowEventController
{
    public function __invoke(
        ShowEventRequest $request,
        GetPublicEventDetailService $service,
    ): EventDetailResource {
        /** @var User|null $viewer */
        $viewer = $request->user('sanctum');
        $detail = $service->execute($request->eventId(), $viewer);

        return new EventDetailResource($detail);
    }
}
