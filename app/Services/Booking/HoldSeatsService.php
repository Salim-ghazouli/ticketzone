<?php

declare(strict_types=1);

namespace App\Services\Booking;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Booking\HoldOrderResultData;
use App\DTOs\Booking\HoldSeatsData;
use App\Enums\EventSeatStatus;
use App\Enums\EventStatus;
use App\Enums\OrderType;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\EventNotFoundException;
use App\Exceptions\Domain\SeatUnavailableException;
use App\Models\Event;
use App\Models\Order;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\SeatHoldRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class HoldSeatsService
{
    public function __construct(
        private SeatHoldRepositoryInterface $seatHolds,
        private OrderRepositoryInterface $orders,
        private AuditLogRepositoryInterface $auditLogs,
        private ConfigRepository $config,
        private AntiOrphanSeatService $antiOrphan,
        private LayoutZoneMetadataResolver $zoneResolver,
    ) {}

    public function execute(HoldSeatsData $data): HoldOrderResultData
    {
        $existingOrder = $this->resolveIdempotentReplay($data);

        if ($existingOrder !== null) {
            return new HoldOrderResultData($existingOrder, wasIdempotentReplay: true);
        }

        $event = $this->resolvePublishedEvent($data->eventId);

        $order = DB::transaction(fn(): Order => $this->acquireSeatsAndCreateOrder($event, $data));

        return new HoldOrderResultData($order, wasIdempotentReplay: false);
    }

    private function resolveIdempotentReplay(HoldSeatsData $data): ?Order
    {
        $existing = $this->orders->findByIdempotencyKeyWithItems($data->idempotencyKey);

        if ($existing === null) {
            return null;
        }

        if ($existing->buyer_user_id !== $data->buyerUserId || $existing->event_id !== $data->eventId) {
            throw BusinessRuleViolationException::withCode(
                'IDEMPOTENCY_KEY_CONFLICT',
                'Idempotency key is already associated with a different request.',
            );
        }

        return $existing;
    }

    private function resolvePublishedEvent(int $eventId): Event
    {
        $event = $this->seatHolds->findBookableEventById($eventId);

        if ($event === null) {
            throw EventNotFoundException::forId($eventId);
        }

        if ($event->status !== EventStatus::Published) {
            throw BusinessRuleViolationException::withCode(
                'EVENT_NOT_BOOKABLE',
                'This event is currently not open for seat reservations.',
            );
        }

        return $event;
    }

    private function lockRequestedSeats(
        int $eventId,
        HoldSeatsData $data,
        string $holdToken,
        CarbonImmutable $expiresAt,
        CarbonImmutable $now,
    ): void {
        foreach ($data->eventSeatIds as $seatId) {
            $acquired = $this->seatHolds->holdSeatAtomically(
                eventId: $eventId,
                eventSeatId: $seatId,
                userId: $data->buyerUserId,
                holdToken: $holdToken,
                expiresAt: $expiresAt,
                now: $now,
            );

            if (! $acquired) {
                throw SeatUnavailableException::forSeats([$seatId]);
            }
        }
    }

    private function persistOrderAndAudit(
        int $eventId,
        HoldSeatsData $data,
        string $holdToken,
        CarbonImmutable $expiresAt,
    ): Order {
        $seats = $this->seatHolds->getHeldSeatsWithPricing($eventId, $data->eventSeatIds);
        $totalAmount = '0.00';
        $currency = 'SYP';
        $items = [];

        foreach ($seats as $seat) {
            /** @var numeric-string $unitPrice */
            $unitPrice = (string) $seat->price;
            $currency = (string) $seat->currency;
            $totalAmount = bcadd($totalAmount, $unitPrice, 2);
            $items[] = ['event_seat_id' => (int) $seat->id, 'unit_price' => $unitPrice];
        }

        /** @var numeric-string $feeRate */
        $feeRate = (string) $this->config->get('ticketzone.booking.platform_fee_rate', '0.10');
        $platformFee = bcmul($totalAmount, $feeRate, 2);

        $order = $this->orders->createPendingOrderWithItems(
            buyerUserId: $data->buyerUserId,
            eventId: $eventId,
            orderType: OrderType::Primary,
            currency: $currency,
            totalAmount: $totalAmount,
            platformFee: $platformFee,
            idempotencyKey: $data->idempotencyKey,
            holdToken: $holdToken,
            expiresAt: $expiresAt,
            items: $items,
        );

        $this->auditLogs->append(new AuditEntryData(
            actorUserId: $data->buyerUserId,
            action: 'seats_held',
            entityType: 'orders',
            entityId: (string) $order->id,
            metadata: ['event_id' => $eventId, 'seats_count' => count($items)],
            ipAddress: $data->ipAddress,
        ));

        return $order;
    }

    private function acquireSeatsAndCreateOrder(Event $event, HoldSeatsData $data): Order
    {
        $now = CarbonImmutable::now('UTC');
        $activeHolds = $this->seatHolds->countActiveHoldsForUser($event->id, $data->buyerUserId, $now);

        if (($activeHolds + count($data->eventSeatIds)) > $event->max_holds_per_user) {
            throw BusinessRuleViolationException::withCode(
                'MAX_HOLDS_EXCEEDED',
                sprintf('You can hold at most %d seats for this event.', $event->max_holds_per_user),
                ['max_holds_per_user' => $event->max_holds_per_user],
            );
        }

        $holdTtl = (int) $this->config->get('ticketzone.booking.hold_ttl_minutes', 10);
        $expiresAt = $now->addMinutes($holdTtl);
        $holdToken = Str::random(48);

        $this->lockRequestedSeats($event->id, $data, $holdToken, $expiresAt, $now);

        $this->validateWholeTableRule($event, $data->eventSeatIds);

        $antiOrphanEnabled = (bool) $this->config->get('ticketzone.booking.anti_orphan_enabled', true)
            && (bool) $event->anti_orphan_enabled;

        if ($antiOrphanEnabled) {
            $this->validateAntiOrphanRule($event->id, $data->eventSeatIds, $now);
        }

        return $this->persistOrderAndAudit($event->id, $data, $holdToken, $expiresAt);
    }

    /**
     * Ensures zones configured with sale_mode='table' are booked as complete tables.
     *
     * @param list<int> $requestedSeatIds
     */
    private function validateWholeTableRule(Event $event, array $requestedSeatIds): void
    {
        $rawSnapshot = $event->layout_snapshot_json;
        $decodedSnapshot = is_string($rawSnapshot)
            ? json_decode($rawSnapshot, true)
            : $rawSnapshot;

        /** @var array<string, mixed>|null $layoutSnapshot */
        $layoutSnapshot = is_array($decodedSnapshot) ? $decodedSnapshot : null;
        $zoneIndex = $this->zoneResolver->indexZones($layoutSnapshot);

        if ($zoneIndex === []) {
            return;
        }

        $rowSeats = $this->seatHolds->getSeatsInRowsForEventSeatIds($event->id, $requestedSeatIds);
        $requestedLookup = array_flip($requestedSeatIds);
        $byTable = [];

        foreach ($rowSeats as $row) {
            $section = (string) $row->section_code;
            $rowLabel = (string) $row->row_label;
            $meta = $this->zoneResolver->resolveForSeat($zoneIndex, $section, $rowLabel);

            if ($meta['sale_mode'] !== 'table') {
                continue;
            }

            $key = $section . '::' . $rowLabel;
            $byTable[$key]['table_code'] = $rowLabel;
            $byTable[$key]['seat_ids'][] = (int) $row->event_seat_id;
        }

        foreach ($byTable as $table) {
            $allIds = $table['seat_ids'];
            $selectedCount = count(array_filter($allIds, static fn(int $id): bool => isset($requestedLookup[$id])));

            if ($selectedCount > 0 && $selectedCount < count($allIds)) {
                throw BusinessRuleViolationException::withCode(
                    'TABLE_MUST_BE_BOOKED_WHOLE',
                    sprintf('Table %s must be booked as a complete table.', $table['table_code']),
                    [
                        'table_code' => $table['table_code'],
                        'required_event_seat_ids' => $allIds,
                    ],
                );
            }
        }
    }

    /**
     * @param list<int> $requestedSeatIds
     */
    private function validateAntiOrphanRule(int $eventId, array $requestedSeatIds, CarbonImmutable $now): void
    {
        $rowSeats = $this->seatHolds->getSeatsInRowsForEventSeatIds($eventId, $requestedSeatIds);
        $requestedLookup = array_flip($requestedSeatIds);
        $grouped = [];

        foreach ($rowSeats as $row) {
            $expiresAt = $row->hold_expires_at !== null
                ? CarbonImmutable::parse((string) $row->hold_expires_at, 'UTC')
                : null;

            $isAvailable = isset($requestedLookup[(int) $row->event_seat_id])
                || (string) $row->status === EventSeatStatus::Available->value
                || ((string) $row->status === EventSeatStatus::Held->value
                    && ($expiresAt === null || $expiresAt->lessThan($now)));

            $key = $row->section_code . '::' . $row->row_label;
            $grouped[$key][] = [
                'event_seat_id' => (int) $row->event_seat_id,
                'row_label' => (string) $row->row_label,
                'seat_index_in_row' => (int) $row->seat_index_in_row,
                'is_available' => $isAvailable,
            ];
        }

        $this->antiOrphan->assertNoNewOrphanSeats($grouped, $requestedSeatIds);
    }
}
