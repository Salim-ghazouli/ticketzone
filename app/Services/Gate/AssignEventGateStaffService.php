<?php

declare(strict_types=1);

namespace App\Services\Gate;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Gate\AssignEventGateStaffData;
use App\Enums\UserRole;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\Event;
use App\Models\EventGateStaff;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\EventGateStaffRepositoryInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final readonly class AssignEventGateStaffService
{
    public function __construct(
        private EventGateStaffRepositoryInterface $assignments,
        private AuditLogRepositoryInterface $auditLogs,
    ) {
    }

    public function execute(AssignEventGateStaffData $data, User $actor): EventGateStaff
    {
        $event = Event::query()
            ->select(['id', 'organizer_user_id'])
            ->where('id', $data->eventId)
            ->first();

        if ($event === null) {
            throw EventNotFoundException::forId($data->eventId);
        }

        if ($actor->role !== UserRole::Admin && $event->organizer_user_id !== $actor->id) {
            throw new AuthorizationException('You are not authorized to manage gate staff for this event.');
        }

        $staffUser = User::query()
            ->select(['id', 'role', 'status'])
            ->where('id', $data->staffUserId)
            ->first();

        if ($staffUser === null || $staffUser->isSuspended() || $staffUser->role !== UserRole::GateStaff) {
            throw BusinessRuleViolationException::withCode(
                'INVALID_GATE_STAFF_USER',
                'Target user must be an active gate_staff account.',
            );
        }

        return DB::transaction(function () use ($data, $actor): EventGateStaff {
            $assignment = $this->assignments->upsertAssignment(
                eventId: $data->eventId,
                staffUserId: $data->staffUserId,
                assignedByUserId: $actor->id,
                assignedGate: $data->assignedGate,
            );

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $actor->id,
                action: 'event_gate_staff_assigned',
                entityType: 'event_gate_staff',
                entityId: (string) $assignment->id,
                metadata: [
                    'event_id' => $data->eventId,
                    'staff_user_id' => $data->staffUserId,
                    'assigned_gate' => $data->assignedGate,
                ],
                ipAddress: $data->ipAddress,
            ));

            return $assignment->load(['staffUser:id,name,phone,role,status']);
        });
    }
}
