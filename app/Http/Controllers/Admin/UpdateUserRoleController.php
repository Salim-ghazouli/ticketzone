<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\DTOs\Admin\UpdateUserRoleData;
use App\Enums\UserRole;
use App\Http\Requests\Admin\UpdateUserRoleRequest;
use App\Services\Admin\UpdateUserRoleService;
use Illuminate\Http\JsonResponse;

final readonly class UpdateUserRoleController
{
    public function __construct(
        private UpdateUserRoleService $service,
    ) {}

    public function __invoke(UpdateUserRoleRequest $request, int $userId): JsonResponse
    {
        $updatedUser = $this->service->execute(new UpdateUserRoleData(
            adminUserId: (int) $request->user()->id,
            targetUserId: $userId,
            newRole: UserRole::from((string) $request->validated('role')),
            ipAddress: $request->ip(),
        ));

        return response()->json([
            'data' => [
                'id' => $updatedUser->id,
                'name' => $updatedUser->name,
                'phone' => $updatedUser->phone,
                'role' => $updatedUser->role->value,
            ],
        ]);
    }
}
