<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\DTOs\Admin\UpdateUserRoleData;
use App\DTOs\Auth\AuditEntryData;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class UpdateUserRoleService
{
    public function __construct(
        private UserRepositoryInterface $users,
        private AuditLogRepositoryInterface $auditLogs,
    ) {}

    public function execute(UpdateUserRoleData $data): User
    {
        if ($data->adminUserId === $data->targetUserId) {
            throw BusinessRuleViolationException::withCode(
                'SELF_ROLE_CHANGE_FORBIDDEN',
                'Admin cannot change their own role.',
            );
        }

        $target = $this->users->findById($data->targetUserId);

        if ($target === null) {
            throw BusinessRuleViolationException::withCode('USER_NOT_FOUND', 'Target user not found.');
        }

        if ($target->role === $data->newRole) {
            return $target; // Idempotent
        }

        return DB::transaction(function () use ($data, $target): User {
            $oldRole = $target->role->value;
            $now = CarbonImmutable::now('UTC');

            $this->users->updateRoleAtomically($target->id, $data->newRole, $now);

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $data->adminUserId,
                action: 'user_role_updated',
                entityType: 'users',
                entityId: (string) $target->id,
                metadata: [
                    'old_role' => $oldRole,
                    'new_role' => $data->newRole->value,
                ],
                ipAddress: $data->ipAddress,
            ));

            /** @var User $refreshed */
            $refreshed = $this->users->findById($target->id);

            return $refreshed;
        });
    }
}
