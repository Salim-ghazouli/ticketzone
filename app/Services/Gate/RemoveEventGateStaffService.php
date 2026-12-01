<?php

declare(strict_types=1);

namespace App\Services\Gate;

use App\DTOs\Auth\AuditEntryData;
use App\Enums\UserRole;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\Event;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\EventGateStaffRepositoryInterface;
use App\Repositories\Contracts\GateDeviceRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final readonly class RemoveEventGateStaffService
{
    public function __construct(
        private EventGateStaffRepositoryInterface $assignments,
        private GateDeviceRepositoryInterface $devices,
        private AuditLogRepositoryInterface $auditLogs,
    ) {
    }

    public function execute(int $eventId, int $staffUserId, User $actor, ?string $ipAddress): int
    {
        $event = Event::query()
            ->select(['id', 'organizer_user_id'])
            ->where('id', $eventId)
            ->first();

        if ($event === null) {
            throw EventNotFoundException::forId($eventId);
        }

        if ($actor->role !== UserRole::Admin && $event->organizer_user_id !== $actor->id) {
            throw new AuthorizationException('You are not authorized to manage gate staff for this event.');
        }

        return DB::transaction(function () use ($eventId, $staffUserId, $actor, $ipAddress): int {
            $removed = $this->assignments->removeAssignment($eventId, $staffUserId);

            if (! $removed) {
                throw BusinessRuleViolationException::withCode(
                    'GATE_STAFF_ASSIGNMENT_NOT_FOUND',
                    'Gate staff assignment not found for this event.',
                );
            }

            $revokedDevices = $this->devices->revokeAllActiveForStaffOnEvent(
                eventId: $eventId,
                staffUserId: $staffUserId,
                now: CarbonImmutable::now('UTC'),
            );

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $actor->id,
                action: 'event_gate_staff_removed',
                entityType: 'events',
                entityId: (string) $eventId,
                metadata: [
                    'staff_user_id' => $staffUserId,
                    'revoked_devices_count' => $revokedDevices,
                ],
                ipAddress: $ipAddress,
            ));

            return $revokedDevices;
        });
    }
}
