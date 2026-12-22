<?php

declare(strict_types=1);

namespace App\Services\Organizer;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Organizer\SendEventNotificationData;
use App\Enums\NotificationStatus;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\NotificationOutboxRepositoryInterface;
use App\Repositories\Contracts\OrganizerEventRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class SendEventNotificationService
{
    public function __construct(
        private OrganizerEventRepositoryInterface $events,
        private TicketRepositoryInterface $tickets,
        private NotificationOutboxRepositoryInterface $outbox,
        private AuditLogRepositoryInterface $auditLogs,
    ) {
    }

    /**
     * @return array{event_id: int, recipients_count: int}
     */
    public function execute(SendEventNotificationData $data, User $actor): array
    {
        $event = $this->events->findEventWithTiers($data->eventId);
        if ($event === null) {
            throw EventNotFoundException::forId($data->eventId);
        }

        if (! Gate::forUser($actor)->allows('manage', $event)) {
            throw new AuthorizationException('You do not own this event.');
        }

        $ownerIds = $this->tickets->distinctActiveOwnerIdsForEvent($event->id);
        $now = CarbonImmutable::now('UTC');
        $payload = json_encode([
            'event_id' => $event->id,
            'title' => $data->title,
            'body' => $data->body,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        DB::transaction(function () use ($ownerIds, $data, $payload, $now, $actor, $event): void {
            $rows = array_map(static fn (int $uid): array => [
                'user_id' => $uid,
                'waitlist_entry_id' => null,
                'type' => 'organizer_announcement',
                'channel' => $data->channel->value,
                'status' => NotificationStatus::Pending->value,
                'payload_json' => $payload,
                'retry_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ], $ownerIds);

            $this->outbox->insertBulk($rows);

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $actor->id,
                action: 'organizer_notification_sent',
                entityType: 'events',
                entityId: (string) $event->id,
                metadata: ['recipients_count' => count($ownerIds), 'channel' => $data->channel->value],
                ipAddress: $data->ipAddress,
            ));
        });

        return ['event_id' => $event->id, 'recipients_count' => count($ownerIds)];
    }
}
