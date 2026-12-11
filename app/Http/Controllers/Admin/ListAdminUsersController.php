<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ListAdminUsersRequest;
use App\Http\Resources\Auth\UserResource;
use App\Services\Admin\ListAdminUsersService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListAdminUsersController
{
    public function __invoke(
        ListAdminUsersRequest $request,
        ListAdminUsersService $service,
    ): AnonymousResourceCollection {
        return UserResource::collection(
            $service->execute($request->search(), $request->roleFilter(), $request->perPage()),
        );
    }
}
