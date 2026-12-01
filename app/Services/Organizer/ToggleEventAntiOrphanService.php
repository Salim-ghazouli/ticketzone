<?php

declare(strict_types=1);

namespace App\Services\Organizer;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Organizer\ToggleEventAntiOrphanData;
use App\Enums\UserRole;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\Event;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final readonly class ToggleEventAntiOrphanService
{
    public function __construct(
        private AuditLogRepositoryInterface $auditLogs,
    ) {}

    public function execute(ToggleEventAntiOrphanData $data, User $actor): Event
    {
        $event = Event::query()
            ->select(['id', 'organizer_user_id', 'title', 'anti_orphan_enabled'])
            ->where('id', $data->eventId)
            ->first();

        if ($event === null) {
            throw EventNotFoundException::forId($data->eventId);
        }

        $isAuthorized = $actor->role === UserRole::Admin
            || $event->organizer_user_id === $actor->id;

        if (! $isAuthorized) {
            throw new AuthorizationException('You are not authorized to modify this event.');
        }

        return DB::transaction(function () use ($event, $data): Event {
            $now = CarbonImmutable::now('UTC');

            Event::query()
                ->where('id', $event->id)
                ->update([
                    'anti_orphan_enabled' => $data->antiOrphanEnabled,
                    'updated_at' => $now,
                ]);

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $data->actorUserId,
                action: 'event_anti_orphan_toggled',
                entityType: 'events',
                entityId: (string) $event->id,
                metadata: ['anti_orphan_enabled' => $data->antiOrphanEnabled],
                ipAddress: $data->ipAddress,
            ));

            $event->anti_orphan_enabled = $data->antiOrphanEnabled;

            return $event;
        });
    }
}
