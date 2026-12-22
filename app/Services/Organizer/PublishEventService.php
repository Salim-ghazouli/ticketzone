<?php

declare(strict_types=1);

namespace App\Services\Organizer;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Organizer\PublishEventData;
use App\Enums\EventSeatStatus;
use App\Enums\EventStatus;
use App\Events\EventPublished;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\EventNotFoundException;
use App\Exceptions\Domain\InvalidStateTransitionException;
use App\Models\Event;
use App\Models\EventTicketTier;
use App\Models\Seat;
use App\Models\User;
use App\Models\VenueLayout;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\OrganizerEventRepositoryInterface;
use App\Repositories\Contracts\VenueLayoutRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class PublishEventService
{
    public function __construct(
        private OrganizerEventRepositoryInterface $events,
        private VenueLayoutRepositoryInterface $layouts,
        private AuditLogRepositoryInterface $auditLogs,
        private ConfigRepository $config,
    ) {}

    public function execute(PublishEventData $data, User $actor): Event
    {
        $event = $this->loadAuthorizedDraft($data->eventId, $actor);
        $layout = $this->resolveMatchingLayout($data->venueLayoutId, $event->venue_id);
        $seats = $this->layouts->getSeatsForLayout($layout->id);
        $seatRows = $this->buildEventSeatRows($event, $seats, $data->sectionTierMap);

        return DB::transaction(fn(): Event => $this->commitPublication($event, $layout, $seatRows, $data));
    }

    private function loadAuthorizedDraft(int $eventId, User $actor): Event
    {
        $event = $this->events->findEventWithTiers($eventId);

        if ($event === null) {
            throw EventNotFoundException::forId($eventId);
        }

        if (! Gate::forUser($actor)->allows('manage', $event)) {
            throw new AuthorizationException('You do not own this event.');
        }

        if ($event->status !== EventStatus::Draft) {
            throw InvalidStateTransitionException::make('events', $event->status->value, EventStatus::Published->value);
        }

        return $event;
    }

    private function resolveMatchingLayout(int $layoutId, int $venueId): VenueLayout
    {
        $layout = $this->layouts->findByIdForVenue($layoutId, $venueId);

        if ($layout === null) {
            throw BusinessRuleViolationException::withCode(
                'VENUE_LAYOUT_MISMATCH',
                'Selected layout does not belong to the event venue.',
                ['venue_id' => $venueId, 'venue_layout_id' => $layoutId],
            );
        }

        return $layout;
    }

    /**
     * @param Collection<int, Seat> $seats
     * @param array<string, int> $sectionTierMap
     * @return list<array<string, mixed>>
     */
    private function buildEventSeatRows(Event $event, Collection $seats, array $sectionTierMap): array
    {
        if ($seats->isEmpty()) {
            throw BusinessRuleViolationException::withCode('EMPTY_VENUE_LAYOUT', 'Selected venue layout has no seats.');
        }

        /** @var array<int, EventTicketTier> $tiersById */
        $tiersById = $event->ticketTiers->keyBy('id')->all();
        $now = CarbonImmutable::now('UTC');
        $rows = [];

        foreach ($seats as $seat) {
            $tierId = $sectionTierMap[$seat->section_code] ?? null;
            if ($tierId === null || ! isset($tiersById[$tierId])) {
                throw BusinessRuleViolationException::withCode(
                    'UNMAPPED_LAYOUT_SECTION',
                    sprintf('Layout section [%s] must be mapped to a valid tier of this event.', $seat->section_code),
                );
            }

            $rows[] = [
                'event_id' => $event->id,
                'seat_id' => $seat->id,
                'tier_id' => $tierId,
                'row_label' => $seat->row_label,
                'seat_index_in_row' => $seat->seat_index_in_row,
                'price' => (string) $tiersById[$tierId]->price,
                'status' => EventSeatStatus::Available->value,
                'held_by_user_id' => null,
                'hold_token' => null,
                'hold_expires_at' => null,
                'version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        return $rows;
    }

    /**
     * @param list<array<string, mixed>> $seatRows
     */
    private function commitPublication(
        Event $event,
        VenueLayout $layout,
        array $seatRows,
        PublishEventData $data,
    ): Event {
        $now = CarbonImmutable::now('UTC');
        $published = $this->events->markPublishedAtomically(
            eventId: $event->id,
            organizerUserId: $event->organizer_user_id,
            venueLayoutId: $layout->id,
            snapshotSchemaVersion: $layout->schema_version,
            layoutSnapshot: $layout->layout_schema_json,
            now: $now,
        );

        if (! $published) {
            throw InvalidStateTransitionException::make('events', $event->status->value, EventStatus::Published->value);
        }

        $chunkSize = (int) $this->config->get('ticketzone.organizer.seat_insert_chunk_size', 500);
        $this->events->bulkInsertEventSeats($seatRows, $chunkSize);

        $this->auditLogs->append(new AuditEntryData(
            actorUserId: $data->organizerUserId,
            action: 'event_published',
            entityType: 'events',
            entityId: (string) $event->id,
            metadata: ['venue_layout_id' => $layout->id, 'generated_seats' => count($seatRows)],
            ipAddress: $data->ipAddress,
        ));

        /** @var Event $refreshed */
        $refreshed = $this->events->findEventWithTiers($event->id);
        $venue = $this->layouts->findVenueById($event->venue_id);

        EventPublished::dispatch(
            eventId: $refreshed->id,
            eventTitle: $refreshed->title,
            categoryId: $refreshed->category_id,
            venueCity: $venue !== null ? (string) $venue->city : '',
        );

        return $refreshed;
    }
}
