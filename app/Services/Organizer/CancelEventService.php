<?php

declare(strict_types=1);

namespace App\Services\Organizer;

use App\DTOs\Auth\AuditEntryData;
use App\Enums\NotificationChannel;
use App\Enums\NotificationStatus;
use App\Exceptions\Domain\EventNotFoundException;
use App\Exceptions\Domain\InvalidStateTransitionException;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\NotificationOutboxRepositoryInterface;
use App\Repositories\Contracts\OrganizerEventRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class CancelEventService
{
    public function __construct(
        private OrganizerEventRepositoryInterface $events,
        private TicketRepositoryInterface $tickets,
        private NotificationOutboxRepositoryInterface $outbox,
        private AuditLogRepositoryInterface $auditLogs,
    ) {
    }

    /**
     * @return array{event_id: int, status: string, notified_ticket_holders: int}
     */
    public function execute(int $eventId, string $reason, User $actor, ?string $ipAddress): array
    {
        $event = $this->events->findEventWithTiers($eventId);
        if ($event === null) {
            throw EventNotFoundException::forId($eventId);
        }

        if (! Gate::forUser($actor)->allows('manage', $event)) {
            throw new AuthorizationException('You do not own this event.');
        }

        $now = CarbonImmutable::now('UTC');

        $notifiedCount = DB::transaction(function () use ($event, $reason, $actor, $ipAddress, $now): int {
            if (! $this->events->cancelEventAtomically($event->id, $now)) {
                throw InvalidStateTransitionException::forTransition('Event', (string) $event->status->value, 'cancelled');
            }

            $ownerIds = $this->tickets->distinctActiveOwnerIdsForEvent($event->id);
            $payload = json_encode([
                'event_id' => $event->id,
                'title' => 'إلغاء فعالية: ' . $event->title,
                'body' => sprintf('نأسف لإبلاغك بإلغاء فعالية "%s". السبب: %s. سيتم معالجة استرداد قيمة تذاكرك تلقائياً.', $event->title, $reason),
                'reason' => $reason,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

            $rows = array_map(static fn (int $uid): array => [
                'user_id' => $uid,
                'waitlist_entry_id' => null,
                'type' => 'event_cancelled',
                'channel' => NotificationChannel::Push->value,
                'status' => NotificationStatus::Pending->value,
                'payload_json' => $payload,
                'retry_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ], $ownerIds);

            $this->outbox->insertBulk($rows);

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $actor->id,
                action: 'event_cancelled',
                entityType: 'events',
                entityId: (string) $event->id,
                metadata: ['reason' => $reason, 'notified_ticket_holders' => count($ownerIds)],
                ipAddress: $ipAddress,
            ));

            return count($ownerIds);
        });

        return [
            'event_id' => $event->id,
            'status' => 'cancelled',
            'notified_ticket_holders' => $notifiedCount,
        ];
    }
}
