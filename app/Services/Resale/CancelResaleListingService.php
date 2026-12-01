<?php

declare(strict_types=1);

namespace App\Services\Resale;

use App\DTOs\Auth\AuditEntryData;
use App\Enums\ResaleListingStatus;
use App\Enums\TicketStatus;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\InvalidStateTransitionException;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\ResaleListingRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final readonly class CancelResaleListingService
{
    public function __construct(
        private ResaleListingRepositoryInterface $listings,
        private TicketRepositoryInterface $tickets,
        private AuditLogRepositoryInterface $auditLogs,
    ) {
    }

    public function execute(int $listingId, int $sellerUserId, ?string $ipAddress): void
    {
        DB::transaction(function () use ($listingId, $sellerUserId, $ipAddress): void {
            $now = CarbonImmutable::now('UTC');
            $ctx = $this->listings->findListingContextForUpdate($listingId);

            if ($ctx === null) {
                throw BusinessRuleViolationException::withCode('RESALE_LISTING_NOT_FOUND', 'Resale listing not found.');
            }

            if ((int) $ctx->seller_user_id !== $sellerUserId) {
                throw new AuthorizationException('You do not own this resale listing.');
            }

            $cancelled = $this->listings->cancelActiveListingAtomically($listingId, $sellerUserId, $now);
            if (! $cancelled) {
                throw InvalidStateTransitionException::make(
                    'resale_listings',
                    (string) $ctx->listing_status,
                    ResaleListingStatus::Cancelled->value,
                );
            }

            $reverted = $this->tickets->transitionStatusAtomically(
                ticketId: (string) $ctx->ticket_id,
                fromStatus: TicketStatus::Listed,
                toStatus: TicketStatus::Valid,
                expectedOwnerUserId: $sellerUserId,
                now: $now,
            );

            if (! $reverted) {
                throw InvalidStateTransitionException::make('tickets', (string) $ctx->ticket_status, TicketStatus::Valid->value);
            }

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $sellerUserId,
                action: 'resale_listing_cancelled',
                entityType: 'resale_listings',
                entityId: (string) $listingId,
                metadata: ['ticket_id' => (string) $ctx->ticket_id],
                ipAddress: $ipAddress,
            ));
        });
    }
}
