<?php
// app/Services/Catalog/ListCategoriesService.php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Models\Category;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ListCategoriesService
{
    public function __construct(
        private CategoryRepositoryInterface $categories,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Category>
     */
    public function execute(int $perPage): LengthAwarePaginator
    {
        return $this->categories->paginateAll($perPage);
    }
}
