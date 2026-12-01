<?php

declare(strict_types=1);

namespace App\Services\Resale;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Resale\PurchaseResaleListingData;
use App\DTOs\Resale\ResalePurchaseResultData;
use App\Enums\PaymentGatewayAdapter;
use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\InvalidStateTransitionException;
use App\Models\Ticket;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\PaymentRepositoryInterface;
use App\Repositories\Contracts\ResaleListingRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use App\Repositories\Contracts\WaitlistRepositoryInterface;
use App\Services\Ledger\DoubleEntryLedgerService;
use App\Services\Ticket\TicketQrSigner;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class PurchaseResaleListingService
{
    public function __construct(
        private ResaleListingRepositoryInterface $listings,
        private TicketRepositoryInterface $tickets,
        private OrderRepositoryInterface $orders,
        private PaymentRepositoryInterface $payments,
        private WaitlistRepositoryInterface $waitlist,
        private DoubleEntryLedgerService $ledgerService,
        private TicketQrSigner $signer,
        private AuditLogRepositoryInterface $auditLogs,
        private ConfigRepository $config,
    ) {
    }

    public function execute(PurchaseResaleListingData $data): ResalePurchaseResultData
    {
        $replay = $this->resolveIdempotentReplay($data);

        if ($replay !== null) {
            return $replay;
        }

        return DB::transaction(fn (): ResalePurchaseResultData => $this->settleEscrowPurchase($data));
    }

    private function resolveIdempotentReplay(PurchaseResaleListingData $data): ?ResalePurchaseResultData
    {
        $existingOrder = $this->orders->findByIdempotencyKeyWithItems($data->idempotencyKey);

        if ($existingOrder === null) {
            return null;
        }

        if ($existingOrder->buyer_user_id !== $data->buyerUserId) {
            throw BusinessRuleViolationException::withCode(
                'IDEMPOTENCY_KEY_CONFLICT',
                'Idempotency key is already associated with another user.',
            );
        }

        /** @var Ticket|null $ticket */
        $ticket = $this->tickets->getTicketsForOrder($existingOrder->id)->first();
        if ($ticket === null) {
            return null;
        }

        return new ResalePurchaseResultData($existingOrder, $ticket, true);
    }

    private function settleEscrowPurchase(PurchaseResaleListingData $data): ResalePurchaseResultData
    {
        $now = CarbonImmutable::now('UTC');
        $ctx = $this->listings->findListingContextForUpdate($data->listingId);

        if ($ctx === null) {
            throw BusinessRuleViolationException::withCode('RESALE_LISTING_NOT_FOUND', 'Resale listing not found.');
        }

        if ((int) $ctx->seller_user_id === $data->buyerUserId) {
            throw BusinessRuleViolationException::withCode('SELF_PURCHASE_FORBIDDEN', 'You cannot purchase your own resale listing.');
        }

        $locked = $this->listings->lockForPurchaseAtomically($data->listingId, $data->buyerUserId, $now);
        if (! $locked) {
            throw InvalidStateTransitionException::make('resale_listings', (string) $ctx->listing_status, 'pending_sale');
        }

        $ticketLocked = $this->tickets->transitionStatusAtomically(
            ticketId: (string) $ctx->ticket_id,
            fromStatus: TicketStatus::Listed,
            toStatus: TicketStatus::PendingSale,
            expectedOwnerUserId: (int) $ctx->seller_user_id,
            now: $now,
        );
        if (! $ticketLocked) {
            throw InvalidStateTransitionException::make('tickets', (string) $ctx->ticket_status, TicketStatus::PendingSale->value);
        }

        return $this->finalizeEscrowAndTransfer($ctx, $data, $now);
    }

    private function finalizeEscrowAndTransfer(
        object $ctx,
        PurchaseResaleListingData $data,
        CarbonImmutable $now,
    ): ResalePurchaseResultData {
        /** @var numeric-string $askingPrice */
        $askingPrice = (string) $ctx->asking_price;
        /** @var numeric-string $feeRate */
        $feeRate = (string) $this->config->get('ticketzone.resale.platform_fee_rate', '0.05');
        $platformFee = bcmul($askingPrice, $feeRate, 2);

        $order = $this->orders->createPaidResaleOrderWithItem(
            buyerUserId: $data->buyerUserId,
            eventId: (int) $ctx->event_id,
            eventSeatId: (int) $ctx->event_seat_id,
            resaleListingId: (int) $ctx->listing_id,
            currency: (string) $ctx->currency,
            askingPrice: $askingPrice,
            platformFee: $platformFee,
            idempotencyKey: $data->idempotencyKey,
            now: $now,
        );

        $payment = $this->payments->createPayment(
            orderId: $order->id,
            adapter: PaymentGatewayAdapter::Mock,
            currency: (string) $ctx->currency,
            amount: $askingPrice,
            status: PaymentStatus::Succeeded,
            idempotencyKey: 'resale-pay-' . $data->idempotencyKey,
            providerRef: 'ESCROW-' . strtoupper(Str::random(14)),
            confirmedAt: $now,
        );
        $this->payments->markReconciledAtomically($payment->id, $now);

        $this->ledgerService->recordResaleEscrowAndSettle(
            orderId: $order->id,
            paymentId: $payment->id,
            sellerUserId: (int) $ctx->seller_user_id,
            currency: (string) $ctx->currency,
            askingPrice: $askingPrice,
            platformFee: $platformFee,
        );

        $newTicket = $this->rotateTicketOwnershipAndQr($ctx, $data->buyerUserId, $order->id, $now);
        $this->listings->markSoldAtomically((int) $ctx->listing_id, $now);
        $this->waitlist->markFulfilledByListingAndUser((int) $ctx->listing_id, $data->buyerUserId, $now);

        $this->auditLogs->append(new AuditEntryData(
            actorUserId: $data->buyerUserId,
            action: 'resale_escrow_completed',
            entityType: 'tickets',
            entityId: $newTicket->id,
            metadata: [
                'listing_id' => (int) $ctx->listing_id,
                'from_user_id' => (int) $ctx->seller_user_id,
                'to_user_id' => $data->buyerUserId,
                'new_version' => $newTicket->version,
            ],
            ipAddress: $data->ipAddress,
        ));

        return new ResalePurchaseResultData($order, $newTicket, false);
    }

    private function rotateTicketOwnershipAndQr(
        object $ctx,
        int $buyerUserId,
        int $orderId,
        CarbonImmutable $now,
    ): Ticket {
        $kid = $this->signer->activeKid();
        $this->tickets->ensureActiveSigningKey($kid, $this->signer->activePublicKeyBase64());

        $currentVersion = (int) $ctx->ticket_version;
        $newVersion = $currentVersion + 1;
        $payload = $this->signer->buildCanonicalPayload((string) $ctx->ticket_id, $newVersion, (int) $ctx->event_id, $kid);
        $newSig = $this->signer->signPayload($payload);

        $transferred = $this->tickets->transferOwnershipAtomically(
            ticketId: (string) $ctx->ticket_id,
            fromUserId: (int) $ctx->seller_user_id,
            toUserId: $buyerUserId,
            orderId: $orderId,
            expectedCurrentVersion: $currentVersion,
            newKid: $kid,
            newQrSignature: $newSig,
            now: $now,
        );

        if (! $transferred) {
            throw InvalidStateTransitionException::make('tickets', 'pending_sale', 'valid');
        }

        /** @var Ticket $refreshed */
        $refreshed = $this->tickets->getTicketsForOrder($orderId)->firstOrFail();

        return $refreshed;
    }
}
