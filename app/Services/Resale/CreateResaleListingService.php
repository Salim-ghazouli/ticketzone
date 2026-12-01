<?php

declare(strict_types=1);

namespace App\Services\Resale;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Resale\CreateResaleListingData;
use App\Enums\NotificationChannel;
use App\Enums\ResaleListingStatus;
use App\Enums\TicketStatus;
use App\Events\Waitlist\WaitlistOfferCreated;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\InvalidStateTransitionException;
use App\Models\ResaleListing;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\NotificationOutboxRepositoryInterface;
use App\Repositories\Contracts\ResaleListingRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use App\Repositories\Contracts\WaitlistRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;

final readonly class CreateResaleListingService
{
    public function __construct(
        private TicketRepositoryInterface $tickets,
        private ResaleListingRepositoryInterface $listings,
        private WaitlistRepositoryInterface $waitlist,
        private NotificationOutboxRepositoryInterface $outbox,
        private AuditLogRepositoryInterface $auditLogs,
        private Dispatcher $events,
        private ConfigRepository $config,
    ) {
    }

    public function execute(CreateResaleListingData $data): ResaleListing
    {
        return DB::transaction(fn (): ResaleListing => $this->createAndMatchWaitlist($data));
    }

    private function createAndMatchWaitlist(CreateResaleListingData $data): ResaleListing
    {
        $now = CarbonImmutable::now('UTC');
        $ctx = $this->tickets->findTicketContextForResaleForUpdate($data->ticketId);

        if ($ctx === null) {
            throw BusinessRuleViolationException::withCode('TICKET_NOT_FOUND', 'Ticket not found.');
        }

        $this->assertResaleEligible($ctx, $data, $now);

        $listed = $this->tickets->transitionStatusAtomically(
            ticketId: (string) $ctx->ticket_id,
            fromStatus: TicketStatus::Valid,
            toStatus: TicketStatus::Listed,
            expectedOwnerUserId: $data->sellerUserId,
            now: $now,
        );

        if (! $listed) {
            throw InvalidStateTransitionException::make('tickets', (string) $ctx->status, TicketStatus::Listed->value);
        }

        return $this->persistListingWithOptionalWaitlistOffer($ctx, $data, $now);
    }

    private function assertResaleEligible(object $ctx, CreateResaleListingData $data, CarbonImmutable $now): void
    {
        if ((int) $ctx->owner_user_id !== $data->sellerUserId) {
            throw new AuthorizationException('You do not own this ticket.');
        }

        if ((string) $ctx->status !== TicketStatus::Valid->value) {
            throw InvalidStateTransitionException::make('tickets', (string) $ctx->status, TicketStatus::Listed->value);
        }

        if (! (bool) $ctx->resale_allowed) {
            throw BusinessRuleViolationException::withCode('RESALE_DISABLED', 'Resale is disabled for this event.');
        }

        $cutoffAt = CarbonImmutable::parse((string) $ctx->starts_at, 'UTC')
            ->subMinutes((int) $ctx->resale_cutoff_minutes);

        if ($now->greaterThan($cutoffAt)) {
            throw BusinessRuleViolationException::withCode('RESALE_CUTOFF_PASSED', 'Resale window has closed for this event.');
        }

        $this->assertWithinPriceCap($ctx, $data->askingPrice);
    }

    private function assertWithinPriceCap(object $ctx, string $askingPrice): void
    {
        /** @var numeric-string $ask */
        $ask = $askingPrice;
        /** @var numeric-string $original */
        $original = (string) $ctx->original_price;
        /** @var numeric-string $markup */
        $markup = (string) $ctx->max_resale_markup_ratio;

        $effectiveCap = $ctx->tier_max_resale_price !== null
            ? (string) $ctx->tier_max_resale_price
            : bcmul($original, $markup, 2);

        /** @var numeric-string $cap */
        $cap = $effectiveCap;

        if (bccomp($ask, '0.00', 2) <= 0 || bccomp($ask, $cap, 2) > 0) {
            throw BusinessRuleViolationException::withCode(
                'RESALE_PRICE_CAP_EXCEEDED',
                sprintf('Asking price must be greater than 0 and at most %s.', $cap),
                ['max_resale_price' => $cap],
            );
        }
    }

    private function persistListingWithOptionalWaitlistOffer(
        object $ctx,
        CreateResaleListingData $data,
        CarbonImmutable $now,
    ): ResaleListing {
        $nextWaiter = $this->waitlist->findNextWaitingEntryForUpdate(
            eventId: (int) $ctx->event_id,
            tierId: (int) $ctx->tier_id,
            excludeUserId: $data->sellerUserId,
        );

        $offerTtl = (int) $this->config->get('ticketzone.waitlist.offer_ttl_minutes', 15);
        $offerExpiresAt = $nextWaiter !== null ? $now->addMinutes($offerTtl) : null;

        $listing = $this->listings->createListing(
            ticketId: (string) $ctx->ticket_id,
            ticketVersionSnapshot: (int) $ctx->version,
            sellerUserId: $data->sellerUserId,
            currency: (string) $ctx->currency,
            askingPrice: $data->askingPrice,
            status: $nextWaiter !== null ? ResaleListingStatus::ReservedWaitlist : ResaleListingStatus::Active,
            lockedByBuyerUserId: $nextWaiter?->user_id,
            lockExpiresAt: $offerExpiresAt,
        );

        if ($nextWaiter !== null && $offerExpiresAt !== null) {
            $this->waitlist->markOfferedAtomically($nextWaiter->id, $listing->id, $offerExpiresAt, $now);
            $outboxLog = $this->outbox->enqueue($nextWaiter->user_id, $nextWaiter->id, NotificationChannel::Push);
            $this->events->dispatch(new WaitlistOfferCreated($outboxLog->id, $nextWaiter->id, $listing->id));
        }

        $this->auditLogs->append(new AuditEntryData(
            actorUserId: $data->sellerUserId,
            action: 'resale_listing_created',
            entityType: 'resale_listings',
            entityId: (string) $listing->id,
            metadata: ['ticket_id' => (string) $ctx->ticket_id, 'reserved_for_waitlist' => $nextWaiter !== null],
            ipAddress: $data->ipAddress,
        ));

        return $listing;
    }
}
