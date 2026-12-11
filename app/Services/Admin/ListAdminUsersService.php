<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\UserRole;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ListAdminUsersService
{
    public function __construct(
        private UserRepositoryInterface $users,
    ) {
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function execute(?string $search, ?UserRole $role, int $perPage): LengthAwarePaginator
    {
        return $this->users->paginateForAdmin($search, $role, $perPage);
    }
}
