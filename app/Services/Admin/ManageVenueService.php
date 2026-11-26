<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\DTOs\Auth\AuditEntryData;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Models\Event;
use App\Models\Venue;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use Illuminate\Support\Facades\DB;

final readonly class ManageVenueService
{
    public function __construct(
        private AuditLogRepositoryInterface $auditLogs,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function create(int $adminUserId, array $attributes, ?string $ipAddress): Venue
    {
        $attributes['owner_user_id'] ??= $adminUserId;
        return DB::transaction(function () use ($adminUserId, $attributes, $ipAddress): Venue {
            $venue = Venue::query()->create($attributes);
            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $adminUserId,
                action: 'venue_created',
                entityType: 'venues',
                entityId: (string) $venue->id,
                metadata: $attributes,
                ipAddress: $ipAddress,
            ));

            return $venue;
        });
    }

    /** @param array<string, mixed> $attributes */
    public function update(int $adminUserId, int $venueId, array $attributes, ?string $ipAddress): Venue
    {
        $venue = Venue::query()->find($venueId);

        if ($venue === null) {
            throw BusinessRuleViolationException::withCode('VENUE_NOT_FOUND', 'Venue not found.');
        }

        return DB::transaction(function () use ($adminUserId, $venue, $attributes, $ipAddress): Venue {
            $venue->update($attributes);

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $adminUserId,
                action: 'venue_updated',
                entityType: 'venues',
                entityId: (string) $venue->id,
                metadata: $attributes,
                ipAddress: $ipAddress,
            ));

            return $venue->refresh();
        });
    }

    public function delete(int $adminUserId, int $venueId, ?string $ipAddress): void
    {
        $venue = Venue::query()->find($venueId);

        if ($venue === null) {
            throw BusinessRuleViolationException::withCode('VENUE_NOT_FOUND', 'Venue not found.');
        }

        if (Event::query()->where('venue_id', $venueId)->exists()) {
            throw BusinessRuleViolationException::withCode(
                'VENUE_IN_USE',
                'Cannot delete a venue that is linked to existing events.',
            );
        }

        DB::transaction(function () use ($adminUserId, $venue, $ipAddress): void {
            $id = (string) $venue->id;
            $venue->delete();

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $adminUserId,
                action: 'venue_deleted',
                entityType: 'venues',
                entityId: $id,
                metadata: [],
                ipAddress: $ipAddress,
            ));
        });
    }
}
