<?php
// app/Http/Controllers/Catalog/ListEventsController.php

declare(strict_types=1);

namespace App\Http\Controllers\Catalog;

use App\Http\Requests\Catalog\ListEventsRequest;
use App\Http\Resources\Catalog\EventSummaryResource;
use App\Services\Catalog\ListPublicEventsService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListEventsController
{
    public function __invoke(
        ListEventsRequest $request,
        ListPublicEventsService $service,
    ): AnonymousResourceCollection {
        $paginator = $service->execute($request->toDto());

        return EventSummaryResource::collection($paginator);
    }
}
