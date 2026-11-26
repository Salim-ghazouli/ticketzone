<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\StoreCategoryRequest;
use App\Http\Requests\Admin\UpdateCategoryRequest;
use App\Services\Admin\ManageCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class AdminCategoryController
{
    public function __construct(
        private ManageCategoryService $service,
    ) {}

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = $this->service->create(
            adminUserId: (int) $request->user()->id,
            attributes: $request->validated(),
            ipAddress: $request->ip(),
        );

        return response()->json(['data' => $category], 201);
    }

    public function update(UpdateCategoryRequest $request, int $categoryId): JsonResponse
    {
        $category = $this->service->update(
            adminUserId: (int) $request->user()->id,
            categoryId: $categoryId,
            attributes: $request->validated(),
            ipAddress: $request->ip(),
        );

        return response()->json(['data' => $category]);
    }

    public function destroy(Request $request, int $categoryId): JsonResponse
    {
        $this->service->delete(
            adminUserId: (int) $request->user()->id,
            categoryId: $categoryId,
            ipAddress: $request->ip(),
        );

        return response()->json(['message' => 'Category deleted successfully.']);
    }
}
