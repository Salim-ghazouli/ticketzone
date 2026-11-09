<?php
// app/Repositories/Contracts/CategoryRepositoryInterface.php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Category;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface CategoryRepositoryInterface
{
    /**
     * @return LengthAwarePaginator<int, Category>
     */
    public function paginateAll(int $perPage): LengthAwarePaginator;
}
