<?php
// app/Services/Organizer/CreateEventService.php

declare(strict_types=1);

namespace App\Services\Organizer;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Organizer\CreateEventData;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Models\Event;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\OrganizerEventRepositoryInterface;
use Illuminate\Support\Facades\DB;

final readonly class CreateEventService
{
    public function __construct(
        private OrganizerEventRepositoryInterface $events,
        private AuditLogRepositoryInterface $auditLogs,
    ) {}

    public function execute(CreateEventData $data): Event
    {
        $this->assertBusinessBounds($data);

        return DB::transaction(function () use ($data): Event {
            $event = $this->events->createDraftEvent($data);
            $tiers = $this->events->createTicketTiers($event->id, $data->tiers);
            $event->setRelation('ticketTiers', $tiers);

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $data->organizerUserId,
                action: 'event_draft_created',
                entityType: 'events',
                entityId: (string) $event->id,
                metadata: ['venue_id' => $data->venueId, 'tiers_count' => $tiers->count()],
                ipAddress: $data->ipAddress,
            ));

            return $event;
        });
    }

    private function assertBusinessBounds(CreateEventData $data): void
    {
        /** @var numeric-string $markup */
        $markup = $data->maxResaleMarkupRatio;
        if (bccomp($markup, '1.00', 2) < 0 || bccomp($markup, '5.00', 2) > 0) {
            throw BusinessRuleViolationException::withCode(
                'INVALID_RESALE_MARKUP',
                'Resale markup ratio must be between 1.00 and 5.00.',
            );
        }

        foreach ($data->tiers as $tier) {
            /** @var numeric-string $price */
            $price = $tier->price;
            if ($tier->maxResalePrice !== null) {
                /** @var numeric-string $cap */
                $cap = $tier->maxResalePrice;
                if (bccomp($cap, $price, 2) < 0) {
                    throw BusinessRuleViolationException::withCode(
                        'INVALID_TIER_RESALE_CAP',
                        sprintf('Tier [%s] max_resale_price cannot be lower than its base price.', $tier->name),
                    );
                }
            }
        }
    }
}
