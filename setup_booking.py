import os

files = {
    "app/Enums/OrderType.php": """<?php

declare(strict_types=1);

namespace App\\Enums;

enum OrderType: string
{
    case Primary = 'primary';
    case Resale = 'resale';
}
""",

    "app/Enums/OrderStatus.php": """<?php

declare(strict_types=1);

namespace App\\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case AwaitingVoucher = 'awaiting_voucher';
    case Paid = 'paid';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case Failed = 'failed';
    case Refunded = 'refunded';
}
""",

    "app/Models/Order.php": """<?php

declare(strict_types=1);

namespace App\\Models;

use App\\Enums\\OrderStatus;
use App\\Enums\\OrderType;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;

final class Order extends Model
{
    protected $table = 'orders';

    protected $fillable = [
        'buyer_user_id',
        'event_id',
        'order_type',
        'status',
        'currency',
        'total_amount',
        'platform_fee',
        'idempotency_key',
        'hold_token',
        'expires_at',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_user_id');
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'order_type' => OrderType::class,
            'status' => OrderStatus::class,
            'total_amount' => 'decimal:2',
            'platform_fee' => 'decimal:2',
            'expires_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
""",

    "app/Models/OrderItem.php": """<?php

declare(strict_types=1);

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

final class OrderItem extends Model
{
    protected $table = 'order_items';

    protected $fillable = [
        'order_id',
        'event_seat_id',
        'resale_listing_id',
        'recipient_user_id',
        'unit_price',
    ];

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    /**
     * @return BelongsTo<EventSeat, $this>
     */
    public function eventSeat(): BelongsTo
    {
        return $this->belongsTo(EventSeat::class, 'event_seat_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
""",

    "app/Repositories/Contracts/SeatHoldRepositoryInterface.php": """<?php

declare(strict_types=1);

namespace App\\Repositories\\Contracts;

use App\\Models\\Event;
use Carbon\\CarbonImmutable;
use Illuminate\\Support\\Collection;

interface SeatHoldRepositoryInterface
{
    public function findBookableEventById(int $eventId): ?Event;

    /**
     * @return Collection<int, object>
     */
    public function getSeatMapForEvent(int $eventId): Collection;

    public function countActiveHoldsForUser(int $eventId, int $userId, CarbonImmutable $now): int;

    public function holdSeatAtomically(
        int $eventId,
        int $eventSeatId,
        int $userId,
        string $holdToken,
        CarbonImmutable $expiresAt,
        CarbonImmutable $now,
    ): bool;

    /**
     * @param list<int> $eventSeatIds
     * @return Collection<int, object>
     */
    public function getHeldSeatsWithPricing(int $eventId, array $eventSeatIds): Collection;

    public function releaseExpiredSeatsBatch(CarbonImmutable $now, int $limit): int;
}
""",

    "app/Repositories/Eloquent/EloquentSeatHoldRepository.php": """<?php

declare(strict_types=1);

namespace App\\Repositories\\Eloquent;

use App\\Enums\\EventSeatStatus;
use App\\Enums\\EventStatus;
use App\\Models\\Event;
use App\\Repositories\\Contracts\\SeatHoldRepositoryInterface;
use Carbon\\CarbonImmutable;
use Illuminate\\Support\\Collection;
use Illuminate\\Support\\Facades\\DB;

final readonly class EloquentSeatHoldRepository implements SeatHoldRepositoryInterface
{
    public function findBookableEventById(int $eventId): ?Event
    {
        return Event::query()
            ->select([
                'id',
                'title',
                'status',
                'starts_at',
                'doors_open_at',
                'max_holds_per_user',
                'snapshot_schema_version',
                'layout_snapshot_json',
            ])
            ->where('id', $eventId)
            ->whereIn('status', EventStatus::publiclyVisibleValues())
            ->first();
    }

    /**
     * @return Collection<int, object>
     */
    public function getSeatMapForEvent(int $eventId): Collection
    {
        return DB::table('event_seats AS es')
            ->join('seats AS s', 's.id', '=', 'es.seat_id')
            ->join('event_ticket_tiers AS tt', 'tt.id', '=', 'es.tier_id')
            ->select([
                'es.id AS event_seat_id',
                'es.tier_id',
                'tt.name AS tier_name',
                'tt.currency',
                'es.price',
                's.section_code',
                'es.row_label',
                'es.seat_index_in_row',
                's.seat_number',
                's.x_coord',
                's.y_coord',
                'es.status',
                'es.held_by_user_id',
                'es.hold_expires_at',
                'es.version',
            ])
            ->where('es.event_id', $eventId)
            ->orderBy('s.section_code')
            ->orderBy('es.row_label')
            ->orderBy('es.seat_index_in_row')
            ->get();
    }

    public function countActiveHoldsForUser(int $eventId, int $userId, CarbonImmutable $now): int
    {
        return DB::table('event_seats')
            ->where('event_id', $eventId)
            ->where('status', EventSeatStatus::Held->value)
            ->where('held_by_user_id', $userId)
            ->where('hold_expires_at', '>=', $now)
            ->count();
    }

    public function holdSeatAtomically(
        int $eventId,
        int $eventSeatId,
        int $userId,
        string $holdToken,
        CarbonImmutable $expiresAt,
        CarbonImmutable $now,
    ): bool {
        // Atomic conditional UPDATE prevents double-booking without SELECT FOR UPDATE gap locks
        $affected = DB::update(
            "UPDATE event_seats
             SET status = ?,
                 held_by_user_id = ?,
                 hold_token = ?,
                 hold_expires_at = ?,
                 version = version + 1,
                 updated_at = ?
             WHERE id = ?
               AND event_id = ?
               AND (
                     status = ?
                     OR (status = ? AND hold_expires_at < ?)
                   )",
            [
                EventSeatStatus::Held->value,
                $userId,
                $holdToken,
                $expiresAt->format('Y-m-d H:i:s'),
                $now->format('Y-m-d H:i:s'),
                $eventSeatId,
                $eventId,
                EventSeatStatus::Available->value,
                EventSeatStatus::Held->value,
                $now->format('Y-m-d H:i:s'),
            ],
        );

        return $affected === 1;
    }

    /**
     * @param list<int> $eventSeatIds
     * @return Collection<int, object>
     */
    public function getHeldSeatsWithPricing(int $eventId, array $eventSeatIds): Collection
    {
        return DB::table('event_seats AS es')
            ->join('event_ticket_tiers AS tt', 'tt.id', '=', 'es.tier_id')
            ->select(['es.id', 'es.price', 'tt.currency'])
            ->where('es.event_id', $eventId)
            ->whereIn('es.id', $eventSeatIds)
            ->orderBy('es.id')
            ->get();
    }

    public function releaseExpiredSeatsBatch(CarbonImmutable $now, int $limit): int
    {
        $nowStr = $now->format('Y-m-d H:i:s');

        // Bounded batch update resets all hold columns atomically to satisfy CHECK & Trigger rules
        return DB::update(
            "UPDATE event_seats
             SET status = ?,
                 held_by_user_id = NULL,
                 hold_token = NULL,
                 hold_expires_at = NULL,
                 version = version + 1,
                 updated_at = ?
             WHERE status = ?
               AND hold_expires_at < ?
             LIMIT ?",
            [
                EventSeatStatus::Available->value,
                $nowStr,
                EventSeatStatus::Held->value,
                $nowStr,
                $limit,
            ],
        );
    }
}
""",

    "app/Repositories/Contracts/OrderRepositoryInterface.php": """<?php

declare(strict_types=1);

namespace App\\Repositories\\Contracts;

use App\\Enums\\OrderType;
use App\\Models\\Order;
use Carbon\\CarbonImmutable;

interface OrderRepositoryInterface
{
    public function findByIdempotencyKeyWithItems(string $idempotencyKey): ?Order;

    /**
     * @param list<array{event_seat_id: int, unit_price: string}> $items
     */
    public function createPendingOrderWithItems(
        int $buyerUserId,
        int $eventId,
        OrderType $orderType,
        string $currency,
        string $totalAmount,
        string $platformFee,
        string $idempotencyKey,
        string $holdToken,
        CarbonImmutable $expiresAt,
        array $items,
    ): Order;

    public function expirePendingOrdersBatch(CarbonImmutable $now, int $limit): int;
}
""",

    "app/Repositories/Eloquent/EloquentOrderRepository.php": """<?php

declare(strict_types=1);

namespace App\\Repositories\\Eloquent;

use App\\Enums\\OrderStatus;
use App\\Enums\\OrderType;
use App\\Models\\Order;
use App\\Repositories\\Contracts\\OrderRepositoryInterface;
use Carbon\\CarbonImmutable;
use Illuminate\\Database\\Eloquent\\Relations\\Relation;
use Illuminate\\Support\\Facades\\DB;

final readonly class EloquentOrderRepository implements OrderRepositoryInterface
{
    public function findByIdempotencyKeyWithItems(string $idempotencyKey): ?Order
    {
        return Order::query()
            ->select([
                'id',
                'buyer_user_id',
                'event_id',
                'order_type',
                'status',
                'currency',
                'total_amount',
                'platform_fee',
                'idempotency_key',
                'hold_token',
                'expires_at',
                'created_at',
            ])
            ->with([
                'items' => static fn (Relation $q) => $q->select([
                    'id',
                    'order_id',
                    'event_seat_id',
                    'unit_price',
                ])->orderBy('event_seat_id'),
            ])
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }

    /**
     * @param list<array{event_seat_id: int, unit_price: string}> $items
     */
    public function createPendingOrderWithItems(
        int $buyerUserId,
        int $eventId,
        OrderType $orderType,
        string $currency,
        string $totalAmount,
        string $platformFee,
        string $idempotencyKey,
        string $holdToken,
        CarbonImmutable $expiresAt,
        array $items,
    ): Order {
        $now = CarbonImmutable::now('UTC');

        $order = Order::query()->create([
            'buyer_user_id' => $buyerUserId,
            'event_id' => $eventId,
            'order_type' => $orderType,
            'status' => OrderStatus::Pending,
            'currency' => $currency,
            'total_amount' => $totalAmount,
            'platform_fee' => $platformFee,
            'idempotency_key' => $idempotencyKey,
            'hold_token' => $holdToken,
            'expires_at' => $expiresAt,
        ]);

        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                'order_id' => $order->id,
                'event_seat_id' => $item['event_seat_id'],
                'resale_listing_id' => null,
                'recipient_user_id' => null,
                'unit_price' => $item['unit_price'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('order_items')->insert($rows);

        /** @var Order $loaded */
        $loaded = $this->findByIdempotencyKeyWithItems($idempotencyKey);

        return $loaded;
    }

    public function expirePendingOrdersBatch(CarbonImmutable $now, int $limit): int
    {
        $nowStr = $now->format('Y-m-d H:i:s');

        return DB::update(
            "UPDATE orders
             SET status = ?,
                 updated_at = ?
             WHERE status = ?
               AND expires_at < ?
             LIMIT ?",
            [
                OrderStatus::Expired->value,
                $nowStr,
                OrderStatus::Pending->value,
                $nowStr,
                $limit,
            ],
        );
    }
}
""",

    "app/DTOs/Booking/EventSeatMapData.php": """<?php

declare(strict_types=1);

namespace App\\DTOs\\Booking;

use App\\Models\\Event;

final readonly class EventSeatMapData
{
    /**
     * @param list<array<string, mixed>> $seats
     */
    public function __construct(
        public Event $event,
        public array $seats,
    ) {
    }
}
""",

    "app/DTOs/Booking/HoldSeatsData.php": """<?php

declare(strict_types=1);

namespace App\\DTOs\\Booking;

final readonly class HoldSeatsData
{
    /** @var list<int> */
    public array $eventSeatIds;

    /**
     * @param list<int> $eventSeatIds
     */
    public function __construct(
        public int $eventId,
        public int $buyerUserId,
        array $eventSeatIds,
        public string $idempotencyKey,
        public ?string $ipAddress,
    ) {
        // Ascending lock ordering prevents deadlocks under multi-seat concurrency
        sort($eventSeatIds, SORT_NUMERIC);
        $this->eventSeatIds = array_values(array_unique($eventSeatIds));
    }
}
""",

    "app/DTOs/Booking/HoldOrderResultData.php": """<?php

declare(strict_types=1);

namespace App\\DTOs\\Booking;

use App\\Models\\Order;

final readonly class HoldOrderResultData
{
    public function __construct(
        public Order $order,
        public bool $wasIdempotentReplay,
    ) {
    }
}
""",

    "app/Policies/OrderPolicy.php": """<?php

declare(strict_types=1);

namespace App\\Policies;

use App\\Models\\Order;
use App\\Models\\User;

final class OrderPolicy
{
    public function create(User $user): bool
    {
        return ! $user->isSuspended() && $user->isPhoneVerified();
    }

    public function view(User $user, Order $order): bool
    {
        return ! $user->isSuspended() && $order->buyer_user_id === $user->id;
    }
}
""",

    "app/Http/Requests/Booking/ShowEventSeatMapRequest.php": """<?php

declare(strict_types=1);

namespace App\\Http\\Requests\\Booking;

use App\\Models\\Event;
use App\\Models\\User;
use Illuminate\\Foundation\\Http\\FormRequest;
use Illuminate\\Support\\Facades\\Gate;

final class ShowEventSeatMapRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $viewer */
        $viewer = $this->user('sanctum');

        return Gate::forUser($viewer)->allows('viewAny', Event::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function eventId(): int
    {
        return (int) $this->route('eventId');
    }

    public function viewerUserId(): ?int
    {
        /** @var User|null $viewer */
        $viewer = $this->user('sanctum');

        return $viewer !== null ? (int) $viewer->id : null;
    }
}
""",

    "app/Http/Requests/Booking/HoldSeatsRequest.php": """<?php

declare(strict_types=1);

namespace App\\Http\\Requests\\Booking;

use App\\DTOs\\Booking\\HoldSeatsData;
use App\\Models\\Order;
use App\\Models\\User;
use Illuminate\\Foundation\\Http\\FormRequest;

final class HoldSeatsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $headerKey = $this->header('Idempotency-Key');

        if (is_string($headerKey) && trim($headerKey) !== '') {
            $this->merge(['idempotency_key' => trim($headerKey)]);
        }
    }

    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('create', Order::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'min:8', 'max:100'],
            'event_seat_ids' => ['required', 'array', 'min:1', 'max:20'],
            'event_seat_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }

    public function toDto(): HoldSeatsData
    {
        /** @var array{idempotency_key: string, event_seat_ids: list<int|string>} $v */
        $v = $this->validated();
        /** @var User $user */
        $user = $this->user();

        return new HoldSeatsData(
            eventId: (int) $this->route('eventId'),
            buyerUserId: (int) $user->id,
            eventSeatIds: array_map('intval', $v['event_seat_ids']),
            idempotencyKey: $v['idempotency_key'],
            ipAddress: $this->ip(),
        );
    }
}
""",

    "app/Services/Booking/GetEventSeatMapService.php": """<?php

declare(strict_types=1);

namespace App\\Services\\Booking;

use App\\DTOs\\Booking\\EventSeatMapData;
use App\\Enums\\EventSeatStatus;
use App\\Exceptions\\Domain\\EventNotFoundException;
use App\\Repositories\\Contracts\\SeatHoldRepositoryInterface;
use Carbon\\CarbonImmutable;

final readonly class GetEventSeatMapService
{
    public function __construct(
        private SeatHoldRepositoryInterface $seatHolds,
    ) {
    }

    public function execute(int $eventId, ?int $viewerUserId): EventSeatMapData
    {
        $event = $this->seatHolds->findBookableEventById($eventId);

        if ($event === null) {
            throw EventNotFoundException::forId($eventId);
        }

        $now = CarbonImmutable::now('UTC');
        $rows = $this->seatHolds->getSeatMapForEvent($event->id);
        $mapped = [];

        foreach ($rows as $row) {
            $mapped[] = $this->mapSeatRow($row, $viewerUserId, $now);
        }

        return new EventSeatMapData($event, $mapped);
    }

    /**
     * @return array<string, mixed>
     */
    private function mapSeatRow(object $row, ?int $viewerUserId, CarbonImmutable $now): array
    {
        $rawStatus = (string) $row->status;
        $expiresAt = $row->hold_expires_at !== null
            ? CarbonImmutable::parse((string) $row->hold_expires_at, 'UTC')
            : null;

        $isExpiredHold = $rawStatus === EventSeatStatus::Held->value
            && ($expiresAt === null || $expiresAt->lessThan($now));

        $effectiveStatus = $isExpiredHold ? EventSeatStatus::Available->value : $rawStatus;
        $isHeldByMe = $effectiveStatus === EventSeatStatus::Held->value
            && $viewerUserId !== null
            && (int) $row->held_by_user_id === $viewerUserId;

        return [
            'event_seat_id' => (int) $row->event_seat_id,
            'tier_id' => (int) $row->tier_id,
            'tier_name' => (string) $row->tier_name,
            'currency' => (string) $row->currency,
            'price' => (string) $row->price,
            'section_code' => (string) $row->section_code,
            'row_label' => (string) $row->row_label,
            'seat_index_in_row' => (int) $row->seat_index_in_row,
            'seat_number' => (string) $row->seat_number,
            'x_coord' => (float) $row->x_coord,
            'y_coord' => (float) $row->y_coord,
            'status' => $effectiveStatus,
            'is_held_by_me' => $isHeldByMe,
            'hold_expires_at' => $isHeldByMe && $expiresAt !== null ? $expiresAt->toIso8601String() : null,
            'version' => (int) $row->version,
        ];
    }
}
""",

    "app/Services/Booking/HoldSeatsService.php": """<?php

declare(strict_types=1);

namespace App\\Services\\Booking;

use App\\DTOs\\Auth\\AuditEntryData;
use App\\DTOs\\Booking\\HoldOrderResultData;
use App\\DTOs\\Booking\\HoldSeatsData;
use App\\Enums\\EventStatus;
use App\\Enums\\OrderType;
use App\\Exceptions\\Domain\\BusinessRuleViolationException;
use App\\Exceptions\\Domain\\EventNotFoundException;
use App\\Exceptions\\Domain\\SeatUnavailableException;
use App\\Models\\Event;
use App\\Models\\Order;
use App\\Repositories\\Contracts\\AuditLogRepositoryInterface;
use App\\Repositories\\Contracts\\OrderRepositoryInterface;
use App\\Repositories\\Contracts\\SeatHoldRepositoryInterface;
use Carbon\\CarbonImmutable;
use Illuminate\\Contracts\\Config\\Repository as ConfigRepository;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;

final readonly class HoldSeatsService
{
    public function __construct(
        private SeatHoldRepositoryInterface $seatHolds,
        private OrderRepositoryInterface $orders,
        private AuditLogRepositoryInterface $auditLogs,
        private ConfigRepository $config,
    ) {
    }

    public function execute(HoldSeatsData $data): HoldOrderResultData
    {
        $existingOrder = $this->resolveIdempotentReplay($data);

        if ($existingOrder !== null) {
            return new HoldOrderResultData($existingOrder, wasIdempotentReplay: true);
        }

        $event = $this->resolvePublishedEvent($data->eventId);

        $order = DB::transaction(fn (): Order => $this->acquireSeatsAndCreateOrder($event, $data));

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

        return $this->persistOrderAndAudit($event->id, $data, $holdToken, $expiresAt);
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
}
""",

    "app/Http/Resources/Booking/EventSeatMapResource.php": """<?php

declare(strict_types=1);

namespace App\\Http\\Resources\\Booking;

use App\\DTOs\\Booking\\EventSeatMapData;
use Illuminate\\Http\\Request;
use Illuminate\\Http\\Resources\\Json\\JsonResource;

/**
 * @property EventSeatMapData $resource
 */
final class EventSeatMapResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'event_id' => $this->resource->event->id,
            'title' => $this->resource->event->title,
            'status' => $this->resource->event->status->value,
            'max_holds_per_user' => $this->resource->event->max_holds_per_user,
            'snapshot_schema_version' => $this->resource->event->snapshot_schema_version,
            'layout_snapshot' => $this->resource->event->layout_snapshot_json,
            'seats' => $this->resource->seats,
        ];
    }
}
""",

    "app/Http/Resources/Booking/SeatHoldOrderResource.php": """<?php

declare(strict_types=1);

namespace App\\Http\\Resources\\Booking;

use App\\Models\\Order;
use App\\Models\\OrderItem;
use Illuminate\\Http\\Request;
use Illuminate\\Http\\Resources\\Json\\JsonResource;

/**
 * @mixin Order
 */
final class SeatHoldOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'order_id' => $this->id,
            'event_id' => $this->event_id,
            'order_type' => $this->order_type->value,
            'status' => $this->status->value,
            'currency' => $this->currency,
            'total_amount' => (string) $this->total_amount,
            'platform_fee' => (string) $this->platform_fee,
            'hold_token' => $this->hold_token,
            'expires_at' => $this->expires_at->toIso8601String(),
            'items' => $this->items->map(static fn (OrderItem $item): array => [
                'event_seat_id' => $item->event_seat_id,
                'unit_price' => (string) $item->unit_price,
            ])->values(),
        ];
    }
}
""",

    "app/Http/Controllers/Booking/ShowEventSeatMapController.php": """<?php

declare(strict_types=1);

namespace App\\Http\\Controllers\\Booking;

use App\\Http\\Requests\\Booking\\ShowEventSeatMapRequest;
use App\\Http\\Resources\\Booking\\EventSeatMapResource;
use App\\Services\\Booking\\GetEventSeatMapService;

final readonly class ShowEventSeatMapController
{
    public function __invoke(
        ShowEventSeatMapRequest $request,
        GetEventSeatMapService $service,
    ): EventSeatMapResource {
        $seatMap = $service->execute($request->eventId(), $request->viewerUserId());

        return new EventSeatMapResource($seatMap);
    }
}
""",

    "app/Http/Controllers/Booking/HoldSeatsController.php": """<?php

declare(strict_types=1);

namespace App\\Http\\Controllers\\Booking;

use App\\Http\\Requests\\Booking\\HoldSeatsRequest;
use App\\Http\\Resources\\Booking\\SeatHoldOrderResource;
use App\\Services\\Booking\\HoldSeatsService;
use Illuminate\\Http\\JsonResponse;
use Symfony\\Component\\HttpFoundation\\Response;

final readonly class HoldSeatsController
{
    public function __invoke(
        HoldSeatsRequest $request,
        HoldSeatsService $service,
    ): JsonResponse {
        $result = $service->execute($request->toDto());
        $status = $result->wasIdempotentReplay ? Response::HTTP_OK : Response::HTTP_CREATED;

        return (new SeatHoldOrderResource($result->order))
            ->response()
            ->setStatusCode($status);
    }
}
""",

    "app/Jobs/Booking/ReleaseExpiredHoldsJob.php": """<?php

declare(strict_types=1);

namespace App\\Jobs\\Booking;

use App\\Repositories\\Contracts\\OrderRepositoryInterface;
use App\\Repositories\\Contracts\\SeatHoldRepositoryInterface;
use Carbon\\CarbonImmutable;
use Illuminate\\Contracts\\Config\\Repository as ConfigRepository;
use Illuminate\\Contracts\\Queue\\ShouldQueue;
use Illuminate\\Foundation\\Queue\\Queueable;
use Illuminate\\Support\\Facades\\Log;

final class ReleaseExpiredHoldsJob implements ShouldQueue
{
    use Queueable;

    public function handle(
        SeatHoldRepositoryInterface $seatHolds,
        OrderRepositoryInterface $orders,
        ConfigRepository $config,
    ): void {
        $now = CarbonImmutable::now('UTC');
        $chunkSize = (int) $config->get('ticketzone.booking.expired_release_chunk_size', 200);

        $releasedSeats = 0;
        do {
            $affectedSeats = $seatHolds->releaseExpiredSeatsBatch($now, $chunkSize);
            $releasedSeats += $affectedSeats;
        } while ($affectedSeats === $chunkSize);

        $expiredOrders = 0;
        do {
            $affectedOrders = $orders->expirePendingOrdersBatch($now, $chunkSize);
            $expiredOrders += $affectedOrders;
        } while ($affectedOrders === $chunkSize);

        if ($releasedSeats > 0 || $expiredOrders > 0) {
            Log::info('Released expired holds and pending orders.', [
                'released_seats' => $releasedSeats,
                'expired_orders' => $expiredOrders,
            ]);
        }
    }
}
""",

    "database/seeders/VenueLayoutSeeder.php": """<?php

declare(strict_types=1);

namespace Database\\Seeders;

use App\\Models\\Venue;
use Carbon\\CarbonImmutable;
use Illuminate\\Database\\Seeder;
use Illuminate\\Support\\Facades\\DB;

final class VenueLayoutSeeder extends Seeder
{
    public function run(): void
    {
        $venue = Venue::query()->select(['id'])->orderBy('id')->first();

        if ($venue === null) {
            return;
        }

        $exists = DB::table('venue_layouts')
            ->where('venue_id', $venue->id)
            ->where('version', 1)
            ->exists();

        if ($exists) {
            return;
        }

        $now = CarbonImmutable::now('UTC');
        $layoutId = DB::table('venue_layouts')->insertGetId([
            'venue_id' => $venue->id,
            'version' => 1,
            'schema_version' => 1,
            'layout_schema_json' => json_encode([
                'stage' => ['position' => 'north', 'label' => 'Main Stage'],
                'sections' => ['VIP', 'MAIN'],
            ], JSON_THROW_ON_ERROR),
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $seats = [];
        // Row A (VIP): 10 seats
        for ($i = 1; $i <= 10; $i++) {
            $seats[] = [
                'venue_layout_id' => $layoutId,
                'section_code' => 'VIP',
                'row_label' => 'A',
                'seat_index_in_row' => $i,
                'seat_number' => 'A' . $i,
                'x_coord' => (float) ($i * 40),
                'y_coord' => 50.0,
                'quality_score' => '95.000',
            ];
        }

        // Rows B & C (MAIN): 20 seats
        foreach (['B' => 100.0, 'C' => 150.0] as $rowLabel => $yCoord) {
            for ($i = 1; $i <= 10; $i++) {
                $seats[] = [
                    'venue_layout_id' => $layoutId,
                    'section_code' => 'MAIN',
                    'row_label' => $rowLabel,
                    'seat_index_in_row' => $i,
                    'seat_number' => $rowLabel . $i,
                    'x_coord' => (float) ($i * 40),
                    'y_coord' => $yCoord,
                    'quality_score' => '75.000',
                ];
            }
        }

        DB::table('seats')->insert($seats);
    }
}
""",

    "tests/Feature/Booking/SeatMapAndHoldFlowTest.php": """<?php

declare(strict_types=1);

use App\\Jobs\\Booking\\ReleaseExpiredHoldsJob;
use App\\Models\\Event;
use App\\Models\\EventTicketTier;
use App\\Models\\User;
use Carbon\\CarbonImmutable;
use Illuminate\\Support\\Facades\\DB;
use Laravel\\Sanctum\\Sanctum;

function seedEventWithSeats(int $seatCount = 3, int $maxHoldsPerUser = 4): array
{
    $event = Event::factory()->create(['max_holds_per_user' => $maxHoldsPerUser]);
    $tier = EventTicketTier::factory()->create([
        'event_id' => $event->id,
        'name' => 'VIP',
        'currency' => 'SYP',
        'price' => '50000.00',
    ]);

    $eventSeatIds = [];
    for ($i = 1; $i <= $seatCount; $i++) {
        $seatId = DB::table('seats')->insertGetId([
            'venue_layout_id' => $event->venue_layout_id,
            'section_code' => 'VIP',
            'row_label' => 'A',
            'seat_index_in_row' => $i,
            'seat_number' => 'A' . $i,
            'x_coord' => (float) ($i * 40),
            'y_coord' => 50.0,
            'quality_score' => '90.000',
        ]);

        $eventSeatIds[] = DB::table('event_seats')->insertGetId([
            'event_id' => $event->id,
            'seat_id' => $seatId,
            'tier_id' => $tier->id,
            'row_label' => 'A',
            'seat_index_in_row' => $i,
            'price' => '50000.00',
            'status' => 'available',
            'held_by_user_id' => null,
            'hold_token' => null,
            'hold_expires_at' => null,
            'version' => 1,
            'created_at' => CarbonImmutable::now('UTC'),
            'updated_at' => CarbonImmutable::now('UTC'),
        ]);
    }

    return [$event, $eventSeatIds];
}

it('returns interactive seat map with lazy expiration and privacy-safe is_held_by_me flag', function (): void {
    [$event, $seatIds] = seedEventWithSeats(3);
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    // Seat 1: active hold by User A; Seat 2: expired hold by User B (must display as available)
    DB::table('event_seats')->where('id', $seatIds[0])->update([
        'status' => 'held',
        'held_by_user_id' => $userA->id,
        'hold_token' => 'active-tok',
        'hold_expires_at' => CarbonImmutable::now('UTC')->addMinutes(8),
    ]);
    DB::table('event_seats')->where('id', $seatIds[1])->update([
        'status' => 'held',
        'held_by_user_id' => $userB->id,
        'hold_token' => 'expired-tok',
        'hold_expires_at' => CarbonImmutable::now('UTC')->subMinute(),
    ]);

    Sanctum::actingAs($userA);

    $this->getJson("/api/v1/events/{$event->id}/seats")
        ->assertOk()
        ->assertJsonCount(3, 'data.seats')
        ->assertJsonPath('data.seats.0.status', 'held')
        ->assertJsonPath('data.seats.0.is_held_by_me', true)
        ->assertJsonPath('data.seats.1.status', 'available')
        ->assertJsonPath('data.seats.1.is_held_by_me', false)
        ->assertJsonPath('data.seats.2.status', 'available');
});

it('acquires seats atomically, supports idempotent retries, and prevents double-hold or partial holds', function (): void {
    [$event, $seatIds] = seedEventWithSeats(3);
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    // 1. User A holds seat 1
    Sanctum::actingAs($userA);
    $firstHold = $this->withHeader('Idempotency-Key', 'hold-idem-key-001')
        ->postJson("/api/v1/events/{$event->id}/holds", [
            'event_seat_ids' => [$seatIds[0]],
        ]);

    $firstHold->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.total_amount', '50000.00')
        ->assertJsonPath('data.platform_fee', '5000.00')
        ->assertJsonCount(1, 'data.items');

    $orderId = (int) $firstHold->json('data.order_id');
    $holdToken = (string) $firstHold->json('data.hold_token');

    // 2. Idempotent retry returns the exact same order without 409 conflict
    $this->withHeader('Idempotency-Key', 'hold-idem-key-001')
        ->postJson("/api/v1/events/{$event->id}/holds", [
            'event_seat_ids' => [$seatIds[0]],
        ])
        ->assertOk()
        ->assertJsonPath('data.order_id', $orderId)
        ->assertJsonPath('data.hold_token', $holdToken);

    // 3. User B tries to hold [seat 2, seat 1] -> seat 1 fails -> seat 2 MUST roll back to available
    Sanctum::actingAs($userB);
    $this->withHeader('Idempotency-Key', 'hold-idem-key-002')
        ->postJson("/api/v1/events/{$event->id}/holds", [
            'event_seat_ids' => [$seatIds[1], $seatIds[0]],
        ])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'SEAT_UNAVAILABLE');

    // Verify zero partial hold leaked on seat 2 and version stayed 1
    $seat2 = DB::table('event_seats')->select(['status', 'held_by_user_id', 'version'])->where('id', $seatIds[1])->first();
    expect($seat2->status)->toBe('available')
        ->and($seat2->held_by_user_id)->toBeNull()
        ->and((int) $seat2->version)->toBe(1);
});

it('enforces max_holds_per_user and blocks unverified users from holding seats', function (): void {
    [$event, $seatIds] = seedEventWithSeats(3, maxHoldsPerUser: 2);
    $unverified = User::factory()->unverified()->create();

    Sanctum::actingAs($unverified);
    $this->withHeader('Idempotency-Key', 'unverified-key-001')
        ->postJson("/api/v1/events/{$event->id}/holds", [
            'event_seat_ids' => [$seatIds[0]],
        ])->assertForbidden();

    $verified = User::factory()->create();
    Sanctum::actingAs($verified);
    $this->withHeader('Idempotency-Key', 'max-hold-key-001')
        ->postJson("/api/v1/events/{$event->id}/holds", [
            'event_seat_ids' => [$seatIds[0], $seatIds[1], $seatIds[2]],
        ])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'MAX_HOLDS_EXCEEDED');
});

it('allows lazy takeover of expired holds and cleans up expired seats and orders via ReleaseExpiredHoldsJob', function (): void {
    [$event, $seatIds] = seedEventWithSeats(2);
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    Sanctum::actingAs($userA);
    $res = $this->withHeader('Idempotency-Key', 'exp-hold-key-001')
        ->postJson("/api/v1/events/{$event->id}/holds", [
            'event_seat_ids' => [$seatIds[0], $seatIds[1]],
        ])->assertCreated();

    $expiredOrderId = (int) $res->json('data.order_id');
    $past = CarbonImmutable::now('UTC')->subMinutes(2);

    // Simulate 10-minute expiration
    DB::table('event_seats')->whereIn('id', [$seatIds[0], $seatIds[1]])->update(['hold_expires_at' => $past]);
    DB::table('orders')->where('id', $expiredOrderId)->update(['expires_at' => $past]);

    // 1. Lazy takeover: User B immediately acquires seat 0 before cron job runs
    Sanctum::actingAs($userB);
    $this->withHeader('Idempotency-Key', 'takeover-key-001')
        ->postJson("/api/v1/events/{$event->id}/holds", [
            'event_seat_ids' => [$seatIds[0]],
        ])->assertCreated();

    // 2. Active cleanup job releases seat 1 back to available and marks User A's order expired
    app()->call([new ReleaseExpiredHoldsJob(), 'handle']);

    $seat1 = DB::table('event_seats')
        ->select(['status', 'held_by_user_id', 'hold_token', 'hold_expires_at'])
        ->where('id', $seatIds[1])
        ->first();

    expect($seat1->status)->toBe('available')
        ->and($seat1->held_by_user_id)->toBeNull()
        ->and($seat1->hold_token)->toBeNull()
        ->and($seat1->hold_expires_at)->toBeNull();

    $this->assertDatabaseHas('orders', [
        'id' => $expiredOrderId,
        'status' => 'expired',
    ]);
});
"""
}

for path, content in files.items():
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path, "w", encoding="utf-8", newline="\n") as f:
        f.write(content)
    print(f"Created: {path}")

print(f"\nDone! Created {len(files)} files successfully.")