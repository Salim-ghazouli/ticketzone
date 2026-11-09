<?php
// app/Repositories/Eloquent/EloquentCategoryRepository.php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\Category;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class EloquentCategoryRepository implements CategoryRepositoryInterface
{
    /**
     * @return LengthAwarePaginator<int, Category>
     */
    public function paginateAll(int $perPage): LengthAwarePaginator
    {
        return Category::query()
            ->select(['id', 'name', 'slug'])
            ->orderBy('name')
            ->paginate($perPage);
    }
}
