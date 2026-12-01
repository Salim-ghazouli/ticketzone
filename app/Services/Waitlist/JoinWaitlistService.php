<?php

declare(strict_types=1);

namespace App\Services\Waitlist;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Waitlist\JoinWaitlistData;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\WaitlistEntry;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\SeatHoldRepositoryInterface;
use App\Repositories\Contracts\WaitlistRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class JoinWaitlistService
{
    public function __construct(
        private SeatHoldRepositoryInterface $seatHolds,
        private WaitlistRepositoryInterface $waitlist,
        private AuditLogRepositoryInterface $auditLogs,
    ) {
    }

    public function execute(JoinWaitlistData $data): WaitlistEntry
    {
        $event = $this->seatHolds->findBookableEventById($data->eventId);

        if ($event === null) {
            throw EventNotFoundException::forId($data->eventId);
        }

        $now = CarbonImmutable::now('UTC');
        $availableInTier = $this->seatHolds->getAvailableSeatsForTier($data->eventId, $data->tierId, $now);

        if ($availableInTier->isNotEmpty()) {
            throw BusinessRuleViolationException::withCode(
                'TIER_SEATS_STILL_AVAILABLE',
                'Primary seats are still available in this tier. Please book directly instead of joining the waitlist.',
            );
        }

        if ($this->waitlist->hasActiveEntry($data->eventId, $data->tierId, $data->userId)) {
            throw BusinessRuleViolationException::withCode(
                'WAITLIST_ALREADY_JOINED',
                'You are already on the waitlist for this event tier.',
            );
        }

        return DB::transaction(function () use ($data): WaitlistEntry {
            $entry = $this->waitlist->createWaitingEntry($data->eventId, $data->tierId, $data->userId);

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $data->userId,
                action: 'waitlist_joined',
                entityType: 'waitlist_entries',
                entityId: (string) $entry->id,
                metadata: ['event_id' => $data->eventId, 'tier_id' => $data->tierId],
                ipAddress: $data->ipAddress,
            ));

            return $entry;
        });
    }
}
