<?php
// app/Repositories/Eloquent/EloquentCategoryRepository.php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\Category;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
final readonly class EloquentCategoryRepository implements CategoryRepositoryInterface
{
    /**
     * @return LengthAwarePaginator<int, Category>
     */
    // عدّل paginateAll() في app/Repositories/Eloquent/EloquentCategoryRepository.php:
    public function paginateAll(int $perPage): LengthAwarePaginator
    {
        $eventCounts = DB::table('events')
            ->selectRaw('category_id, COUNT(*) AS events_count')
            ->whereIn('status', ['published', 'sold_out'])
            ->groupBy('category_id');

        return DB::table('categories AS c')
            ->leftJoinSub($eventCounts, 'ec', 'ec.category_id', '=', 'c.id')
            ->select([
                'c.id',
                'c.name',
                'c.slug',
                DB::raw('COALESCE(ec.events_count, 0) AS events_count'),
            ])
            ->orderBy('c.name')
            ->paginate($perPage);
    }
}
