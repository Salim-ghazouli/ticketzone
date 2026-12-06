<?php

declare(strict_types=1);

namespace App\Services\Organizer;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Organizer\UpdateEventSettingsData;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\Event;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\OrganizerEventRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class UpdateEventSettingsService
{
    public function __construct(
        private OrganizerEventRepositoryInterface $events,
        private AuditLogRepositoryInterface $auditLogs,
    ) {
    }

    public function execute(UpdateEventSettingsData $data, User $actor): Event
    {
        $event = $this->events->findEventWithTiers($data->eventId);

        if ($event === null) {
            throw EventNotFoundException::forId($data->eventId);
        }

        if (! Gate::forUser($actor)->allows('manage', $event)) {
            throw new AuthorizationException('You do not own this event.');
        }

        $markup = $data->maxResaleMarkupRatio ?? (string) $event->max_resale_markup_ratio;
        /** @var numeric-string $markupStr */
        $markupStr = $markup;
        if (bccomp($markupStr, '1.00', 2) < 0 || bccomp($markupStr, '5.00', 2) > 0) {
            throw BusinessRuleViolationException::withCode(
                'INVALID_RESALE_MARKUP',
                'Resale markup ratio must be between 1.00 and 5.00.',
            );
        }

        $targetAntiOrphan = $data->antiOrphanEnabled ?? (bool) $event->anti_orphan_enabled;
        $targetMaxHolds = $data->maxHoldsPerUser ?? $event->max_holds_per_user;
        $targetResale = $data->resaleAllowed ?? $event->resale_allowed;
        $targetCutoff = $data->resaleCutoffMinutes ?? $event->resale_cutoff_minutes;

        return DB::transaction(function () use (
            $event,
            $actor,
            $data,
            $targetAntiOrphan,
            $targetMaxHolds,
            $targetResale,
            $markupStr,
            $targetCutoff
        ): Event {
            $this->events->updateEventSettingsAtomically(
                eventId: $event->id,
                antiOrphanEnabled: $targetAntiOrphan,
                maxHoldsPerUser: $targetMaxHolds,
                resaleAllowed: $targetResale,
                maxResaleMarkupRatio: $markupStr,
                resaleCutoffMinutes: $targetCutoff,
                now: CarbonImmutable::now('UTC'),
            );

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $actor->id,
                action: 'event_settings_updated',
                entityType: 'events',
                entityId: (string) $event->id,
                metadata: [
                    'anti_orphan_enabled' => $targetAntiOrphan,
                    'max_holds_per_user' => $targetMaxHolds,
                    'resale_allowed' => $targetResale,
                ],
                ipAddress: $data->ipAddress,
            ));

            /** @var Event $refreshed */
            $refreshed = $this->events->findEventWithTiers($event->id);

            return $refreshed;
        });
    }
}
