<?php
// app/Services/Organizer/GetOrganizerDashboardService.php

declare(strict_types=1);

namespace App\Services\Organizer;

use App\DTOs\Organizer\OrganizerDashboardData;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\User;
use App\Repositories\Contracts\OrganizerEventRepositoryInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

final readonly class GetOrganizerDashboardService
{
    public function __construct(
        private OrganizerEventRepositoryInterface $events,
    ) {}

    public function execute(int $eventId, User $actor): OrganizerDashboardData
    {
        $event = $this->events->findEventWithTiers($eventId);

        if ($event === null) {
            throw EventNotFoundException::forId($eventId);
        }

        if (! Gate::forUser($actor)->allows('manage', $event)) {
            throw new AuthorizationException('You do not own this event.');
        }

        $occupancy = $this->events->getSeatOccupancyCounts($event->id);
        $tiers = $this->events->getTierOccupancyBreakdown($event->id);
        $ledger = $this->events->getLedgerOrganizerRevenueTotals($event->id);

        /** @var numeric-string $credits */
        $credits = $ledger['gross_credits'];
        /** @var numeric-string $debits */
        $debits = $ledger['total_debits'];

        return new OrganizerDashboardData(
            event: $event,
            occupancy: $occupancy,
            occupancyPercent: $this->calculateOccupancyPercent($occupancy['sold'], $occupancy['total']),
            tiers: $tiers,
            currency: $ledger['currency'],
            grossCredits: $credits,
            totalDebits: $debits,
            netRevenue: bcsub($credits, $debits, 2),
        );
    }

    private function calculateOccupancyPercent(int $sold, int $total): string
    {
        if ($total === 0) {
            return '0.00';
        }

        return bcdiv(bcmul((string) $sold, '100', 2), (string) $total, 2);
    }
}
