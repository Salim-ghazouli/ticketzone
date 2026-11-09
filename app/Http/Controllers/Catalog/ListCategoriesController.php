<?php
// app/Http/Controllers/Catalog/ListCategoriesController.php

declare(strict_types=1);

namespace App\Http\Controllers\Catalog;

use App\Http\Requests\Catalog\ListCategoriesRequest;
use App\Http\Resources\Catalog\CategoryResource;
use App\Services\Catalog\ListCategoriesService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListCategoriesController
{
    public function __invoke(
        ListCategoriesRequest $request,
        ListCategoriesService $service,
    ): AnonymousResourceCollection {
        $paginator = $service->execute($request->perPage());

        return CategoryResource::collection($paginator);
    }
}
