<?php

declare(strict_types=1);

namespace App\Services\Waitlist;

use App\Repositories\Contracts\WaitlistRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ListMyWaitlistService
{
    public function __construct(
        private WaitlistRepositoryInterface $waitlist,
    ) {
    }

    /**
     * @return LengthAwarePaginator<int, object>
     */
    public function execute(int $userId, int $perPage): LengthAwarePaginator
    {
        return $this->waitlist->paginateForUser($userId, $perPage);
    }
}
