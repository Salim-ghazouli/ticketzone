<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\EventSeatStatus;
use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Category;
use App\Models\Event;
use App\Models\EventTicketTier;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

final class DemoTestDataSeeder extends Seeder
{
    private const DEMO_PASSWORD = 'Password123';
    private const SENTINEL_IDEMPOTENCY_KEY = 'demo-order-paid-001';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoTestDataSeeder cannot run in production.');
        }

        if (DB::table('orders')->where('idempotency_key', self::SENTINEL_IDEMPOTENCY_KEY)->exists()) {
            $this->command?->warn('Demo test data already exists. Skipping to protect append-only records.');

            return;
        }

        $summary = DB::transaction(function (): array {
            $now = CarbonImmutable::now('UTC');
            $users = $this->seedUsers($now);
            $catalog = $this->seedCatalogAndVenues($users, $now);
            $inventory = $this->seedEventsAndSeats($users, $catalog, $now);

            $this->seedPaidOrderWithTicketsAndLedger($users, $inventory, $now);
            $this->seedActiveExpiredAndVoucherHolds($users, $inventory, $now);

            return [
                'published_event_id' => $inventory['published_event']->id,
                'draft_event_id' => $inventory['draft_event']->id,
                'hamra_layout_id' => $catalog['hamra_layout_id'],
                'available_vip_seat_id' => $inventory['event_seat_ids']['A3'],
                'available_main_seat_id' => $inventory['event_seat_ids']['B4'],
            ];
        });

        $this->command?->info('TicketZone demo dataset seeded successfully!');
        $this->command?->table(
            ['Key', 'Value'],
            [
                ['Demo Password (all demo users)', self::DEMO_PASSWORD],
                ['Customer A (2 tickets + 1 active hold)', '+963955000001'],
                ['Customer B (expired hold + voucher)', '+963955000002'],
                ['Organizer', '+963911000001'],
                ['Payment Agent', '+963933000001'],
                ['Published Event ID (20 seats, 15 available)', (string) $summary['published_event_id']],
                ['Draft Event ID (Al-Hamra)', (string) $summary['draft_event_id']],
                ['Al-Hamra Layout ID (for publish test)', (string) $summary['hamra_layout_id']],
                ['Sample Available Seat IDs', $summary['available_vip_seat_id'] . ', ' . $summary['available_main_seat_id']],
            ],
        );
    }

    /**
     * @return array<string, User>
     */
    private function seedUsers(CarbonImmutable $now): array
    {
        $passwordHash = Hash::make(self::DEMO_PASSWORD);
        $specs = [
            'admin' => ['System Admin', '+963900000001', UserRole::Admin, $now],
            'organizer' => ['Damascus Events Organizer', '+963911000001', UserRole::Organizer, $now],
            'venue_owner' => ['Opera Venue Owner', '+963922000001', UserRole::VenueOwner, $now],
            'payment_agent' => ['Al-Sham Payment Agent', '+963933000001', UserRole::PaymentAgent, $now],
            'gate_staff' => ['Gate A Scanner Staff', '+963944000001', UserRole::GateStaff, $now],
            'customer_a' => ['Salim Customer A', '+963955000001', UserRole::Customer, $now],
            'customer_b' => ['Omar Customer B', '+963955000002', UserRole::Customer, $now],
            'customer_unverified' => ['Unverified Customer C', '+963955000003', UserRole::Customer, null],
        ];

        $result = [];
        foreach ($specs as $key => [$name, $phone, $role, $verifiedAt]) {
            $result[$key] = User::query()->firstOrCreate(
                ['phone' => $phone],
                [
                    'name' => $name,
                    'phone_verified_at' => $verifiedAt,
                    'password_hash' => $passwordHash,
                    'role' => $role,
                    'preferences_schema_version' => 1,
                    'preferences_json' => null,
                    'status' => UserStatus::Active,
                ],
            );
        }

        return $result;
    }

    /**
     * @param array<string, User> $users
     * @return array{categories: array<string, Category>, venue_opera: Venue, venue_hamra: Venue, opera_layout_id: int, hamra_layout_id: int, opera_seat_ids: array<string, int>}
     */
    private function seedCatalogAndVenues(array $users, CarbonImmutable $now): array
    {
        $categories = [
            'music' => Category::query()->firstOrCreate(['slug' => 'music'], ['name' => 'Music']),
            'theater' => Category::query()->firstOrCreate(['slug' => 'theater'], ['name' => 'Theater']),
            'tech' => Category::query()->firstOrCreate(['slug' => 'tech-conferences'], ['name' => 'Tech & Conferences']),
        ];

        $users['customer_a']->update([
            'preferences_json' => [
                'favorite_category_ids' => [$categories['music']->id],
                'preferred_city' => 'Damascus',
                'max_ticket_price' => '100000.00',
            ],
        ]);

        $opera = Venue::query()->firstOrCreate(
            ['name' => 'Damascus Opera House', 'city' => 'Damascus'],
            [
                'owner_user_id' => $users['venue_owner']->id,
                'address' => 'Umayyad Square, Damascus',
                'total_capacity' => 500,
            ],
        );

        $hamra = Venue::query()->firstOrCreate(
            ['name' => 'Al-Hamra Theater', 'city' => 'Damascus'],
            [
                'owner_user_id' => $users['venue_owner']->id,
                'address' => 'Al-Hamra Street, Damascus',
                'total_capacity' => 300,
            ],
        );

        $operaLayoutId = $this->createVenueLayout($opera->id, ['VIP', 'MAIN'], $now);
        $operaSeatIds = $this->createSeatsForLayout($operaLayoutId, [
            ['section' => 'VIP', 'row' => 'A', 'y' => 50.0, 'quality' => '95.000'],
            ['section' => 'MAIN', 'row' => 'B', 'y' => 110.0, 'quality' => '75.000'],
        ]);

        $hamraLayoutId = $this->createVenueLayout($hamra->id, ['STANDARD'], $now);
        $this->createSeatsForLayout($hamraLayoutId, [
            ['section' => 'STANDARD', 'row' => 'A', 'y' => 60.0, 'quality' => '80.000'],
        ]);

        return [
            'categories' => $categories,
            'venue_opera' => $opera,
            'venue_hamra' => $hamra,
            'opera_layout_id' => $operaLayoutId,
            'hamra_layout_id' => $hamraLayoutId,
            'opera_seat_ids' => $operaSeatIds,
        ];
    }

    /**
     * @param list<string> $sections
     */
    private function createVenueLayout(int $venueId, array $sections, CarbonImmutable $now): int
    {
        $nextVersion = ((int) DB::table('venue_layouts')->where('venue_id', $venueId)->max('version')) + 1;

        return (int) DB::table('venue_layouts')->insertGetId([
            'venue_id' => $venueId,
            'version' => $nextVersion,
            'schema_version' => 1,
            'layout_schema_json' => json_encode([
                'stage' => ['position' => 'north', 'label' => 'Main Stage'],
                'sections' => $sections,
            ], JSON_THROW_ON_ERROR),
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @param list<array{section: string, row: string, y: float, quality: string}> $rows
     * @return array<string, int>
     */
    private function createSeatsForLayout(int $layoutId, array $rows): array
    {
        $seatIds = [];

        foreach ($rows as $cfg) {
            for ($i = 1; $i <= 10; $i++) {
                $label = $cfg['row'] . $i;
                $seatIds[$label] = (int) DB::table('seats')->insertGetId([
                    'venue_layout_id' => $layoutId,
                    'section_code' => $cfg['section'],
                    'row_label' => $cfg['row'],
                    'seat_index_in_row' => $i,
                    'seat_number' => $label,
                    'x_coord' => (float) ($i * 40),
                    'y_coord' => $cfg['y'],
                    'quality_score' => $cfg['quality'],
                ]);
            }
        }

        return $seatIds;
    }

    /**
     * @param array<string, User> $users
     * @param array{categories: array<string, Category>, venue_opera: Venue, venue_hamra: Venue, opera_layout_id: int, hamra_layout_id: int, opera_seat_ids: array<string, int>} $catalog
     * @return array{published_event: Event, draft_event: Event, vip_tier: EventTicketTier, main_tier: EventTicketTier, event_seat_ids: array<string, int>}
     */
    private function seedEventsAndSeats(array $users, array $catalog, CarbonImmutable $now): array
    {
        $startsAt = $now->addDays(14)->setTime(19, 0);

        $publishedEvent = Event::query()->create([
            'organizer_user_id' => $users['organizer']->id,
            'venue_id' => $catalog['venue_opera']->id,
            'venue_layout_id' => $catalog['opera_layout_id'],
            'category_id' => $catalog['categories']['music']->id,
            'title' => 'Damascus Symphony Night',
            'description' => 'Live classical orchestra performance at Damascus Opera House.',
            'starts_at' => $startsAt,
            'doors_open_at' => $startsAt->subHours(2),
            'status' => EventStatus::Published,
            'resale_allowed' => true,
            'max_resale_markup_ratio' => '1.25',
            'resale_cutoff_minutes' => 120,
            'max_holds_per_user' => 6,
            'snapshot_schema_version' => 1,
            'layout_snapshot_json' => ['stage' => ['position' => 'north'], 'sections' => ['VIP', 'MAIN']],
        ]);

        $vipTier = EventTicketTier::query()->create([
            'event_id' => $publishedEvent->id,
            'name' => 'VIP',
            'currency' => 'SYP',
            'price' => '100000.00',
            'max_resale_price' => '120000.00',
            'assigned_gate' => 'Gate-1',
        ]);

        $mainTier = EventTicketTier::query()->create([
            'event_id' => $publishedEvent->id,
            'name' => 'Main Hall',
            'currency' => 'SYP',
            'price' => '50000.00',
            'max_resale_price' => null,
            'assigned_gate' => 'Gate-2',
        ]);

        $draftEvent = Event::query()->create([
            'organizer_user_id' => $users['organizer']->id,
            'venue_id' => $catalog['venue_hamra']->id,
            'venue_layout_id' => null,
            'category_id' => $catalog['categories']['tech']->id,
            'title' => 'Damascus Tech Summit 2026',
            'description' => 'Draft conference event ready for organizer publish endpoint testing.',
            'starts_at' => $now->addDays(30)->setTime(10, 0),
            'doors_open_at' => $now->addDays(30)->setTime(9, 0),
            'status' => EventStatus::Draft,
            'resale_allowed' => true,
            'max_resale_markup_ratio' => '1.20',
            'resale_cutoff_minutes' => 120,
            'max_holds_per_user' => 4,
            'snapshot_schema_version' => 1,
            'layout_snapshot_json' => null,
        ]);

        EventTicketTier::query()->create([
            'event_id' => $draftEvent->id,
            'name' => 'Standard',
            'currency' => 'SYP',
            'price' => '30000.00',
            'max_resale_price' => null,
            'assigned_gate' => 'Gate-Main',
        ]);

        $eventSeatIds = $this->instantiateEventSeats($publishedEvent->id, $vipTier, $mainTier, $catalog['opera_seat_ids'], $now);

        return [
            'published_event' => $publishedEvent,
            'draft_event' => $draftEvent,
            'vip_tier' => $vipTier,
            'main_tier' => $mainTier,
            'event_seat_ids' => $eventSeatIds,
        ];
    }

    /**
     * @param array<string, int> $seatIds
     * @return array<string, int>
     */
    private function instantiateEventSeats(
        int $eventId,
        EventTicketTier $vipTier,
        EventTicketTier $mainTier,
        array $seatIds,
        CarbonImmutable $now,
    ): array {
        $eventSeatIds = [];

        foreach ($seatIds as $seatNumber => $seatId) {
            $isVip = str_starts_with($seatNumber, 'A');
            $rowLabel = substr($seatNumber, 0, 1);
            $seatIndex = (int) substr($seatNumber, 1);

            $eventSeatIds[$seatNumber] = (int) DB::table('event_seats')->insertGetId([
                'event_id' => $eventId,
                'seat_id' => $seatId,
                'tier_id' => $isVip ? $vipTier->id : $mainTier->id,
                'row_label' => $rowLabel,
                'seat_index_in_row' => $seatIndex,
                'price' => $isVip ? (string) $vipTier->price : (string) $mainTier->price,
                'status' => EventSeatStatus::Available->value,
                'held_by_user_id' => null,
                'hold_token' => null,
                'hold_expires_at' => null,
                'version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return $eventSeatIds;
    }

    /**
     * @param array<string, User> $users
     * @param array{published_event: Event, draft_event: Event, vip_tier: EventTicketTier, main_tier: EventTicketTier, event_seat_ids: array<string, int>} $inv
     */
    private function seedPaidOrderWithTicketsAndLedger(array $users, array $inv, CarbonImmutable $now): void
    {
        $event = $inv['published_event'];
        $buyer = $users['customer_a'];
        $soldSeatIds = [$inv['event_seat_ids']['A1'], $inv['event_seat_ids']['A2']];

        DB::table('event_seats')->whereIn('id', $soldSeatIds)->update([
            'status' => EventSeatStatus::Sold->value,
            'version' => 2,
            'updated_at' => $now,
        ]);

        $orderId = (int) DB::table('orders')->insertGetId([
            'buyer_user_id' => $buyer->id,
            'event_id' => $event->id,
            'order_type' => OrderType::Primary->value,
            'status' => OrderStatus::Paid->value,
            'currency' => 'SYP',
            'total_amount' => '200000.00',
            'platform_fee' => '20000.00',
            'idempotency_key' => self::SENTINEL_IDEMPOTENCY_KEY,
            'hold_token' => 'demo-paid-hold-token-001',
            'expires_at' => $now->addMinutes(10),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ($soldSeatIds as $esId) {
            DB::table('order_items')->insert([
                'order_id' => $orderId,
                'event_seat_id' => $esId,
                'resale_listing_id' => null,
                'recipient_user_id' => null,
                'unit_price' => '100000.00',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $paymentId = (int) DB::table('payments')->insertGetId([
            'order_id' => $orderId,
            'gateway_adapter' => 'mock',
            'currency' => 'SYP',
            'amount' => '200000.00',
            'status' => 'succeeded',
            'idempotency_key' => 'demo-pay-paid-001',
            'provider_ref' => 'mock_demo_tx_001',
            'confirmed_at' => $now,
            'reconciled_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->seedBalancedLedgerForPrimarySale($orderId, $paymentId, $users['organizer']->id, '200000.00', '20000.00', $now);
        $this->seedEd25519SignedTickets($event->id, $orderId, $buyer->id, $soldSeatIds, $inv['vip_tier']->assigned_gate, $now);
    }

    private function seedBalancedLedgerForPrimarySale(
        int $orderId,
        int $paymentId,
        int $organizerUserId,
        string $grossAmount,
        string $platformFee,
        CarbonImmutable $now,
    ): void {
        /** @var numeric-string $grossAmount */
        /** @var numeric-string $platformFee */
        $organizerShare = bcsub($grossAmount, $platformFee, 2);

        $gatewayAccId = $this->findOrCreateLedgerAccount(null, 'gateway', 'gateway', 'SYP', $now);
        $organizerAccId = $this->findOrCreateLedgerAccount($organizerUserId, 'organizer', 'organizer', 'SYP', $now);
        $revenueAccId = $this->findOrCreateLedgerAccount(null, 'system', 'revenue', 'SYP', $now);

        $txId = (int) DB::table('ledger_transactions')->insertGetId([
            'order_id' => $orderId,
            'payment_id' => $paymentId,
            'refund_id' => null,
            'tx_type' => 'primary_sale',
            'idempotency_key' => 'demo-ltx-paid-001',
            'created_at' => $now,
        ]);

        DB::table('ledger_entries')->insert([
            ['ledger_transaction_id' => $txId, 'account_id' => $gatewayAccId, 'direction' => 'debit', 'amount' => $grossAmount, 'created_at' => $now],
            ['ledger_transaction_id' => $txId, 'account_id' => $organizerAccId, 'direction' => 'credit', 'amount' => $organizerShare, 'created_at' => $now],
            ['ledger_transaction_id' => $txId, 'account_id' => $revenueAccId, 'direction' => 'credit', 'amount' => $platformFee, 'created_at' => $now],
        ]);
    }

    private function findOrCreateLedgerAccount(
        ?int $ownerUserId,
        string $ownerType,
        string $accountType,
        string $currency,
        CarbonImmutable $now,
    ): int {
        $query = DB::table('ledger_accounts')
            ->where('owner_type', $ownerType)
            ->where('account_type', $accountType)
            ->where('currency', $currency);

        $ownerUserId === null ? $query->whereNull('owner_user_id') : $query->where('owner_user_id', $ownerUserId);

        $existing = $query->value('id');
        if ($existing !== null) {
            return (int) $existing;
        }

        return (int) DB::table('ledger_accounts')->insertGetId([
            'owner_user_id' => $ownerUserId,
            'owner_type' => $ownerType,
            'account_type' => $accountType,
            'currency' => $currency,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @param list<int> $eventSeatIds
     */
    private function seedEd25519SignedTickets(
        int $eventId,
        int $orderId,
        int $ownerUserId,
        array $eventSeatIds,
        string $assignedGate,
        CarbonImmutable $now,
    ): void {
        $kid = 'tz-demo-key-v1';
        $keypair = sodium_crypto_sign_keypair();
        $publicKeyB64 = base64_encode(sodium_crypto_sign_publickey($keypair));
        $secretKey = sodium_crypto_sign_secretkey($keypair);

        DB::table('signing_keys')->insertOrIgnore([
            'kid' => $kid,
            'public_key' => $publicKeyB64,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ($eventSeatIds as $esId) {
            $ticketId = (string) Str::uuid();
            $payload = sprintf('%s|%d|%d|%s', $ticketId, 1, $eventId, $kid);
            $signatureB64 = base64_encode(sodium_crypto_sign_detached($payload, $secretKey));

            DB::table('tickets')->insert([
                'id' => $ticketId,
                'event_id' => $eventId,
                'event_seat_id' => $esId,
                'owner_user_id' => $ownerUserId,
                'current_order_id' => $orderId,
                'version' => 1,
                'status' => 'valid',
                'assigned_gate' => $assignedGate,
                'kid' => $kid,
                'qr_signature' => $signatureB64,
                'used_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('ticket_ownership_history')->insert([
                'ticket_id' => $ticketId,
                'from_user_id' => null,
                'to_user_id' => $ownerUserId,
                'order_id' => $orderId,
                'new_version' => 1,
                'transferred_at' => $now,
            ]);
        }
    }

    /**
     * @param array<string, User> $users
     * @param array{published_event: Event, draft_event: Event, vip_tier: EventTicketTier, main_tier: EventTicketTier, event_seat_ids: array<string, int>} $inv
     */
    private function seedActiveExpiredAndVoucherHolds(array $users, array $inv, CarbonImmutable $now): void
    {
        $eventId = $inv['published_event']->id;

        $this->createHeldSeatWithOrder(
            eventId: $eventId,
            eventSeatId: $inv['event_seat_ids']['B1'],
            buyerUserId: $users['customer_a']->id,
            orderStatus: OrderStatus::Pending,
            idempotencyKey: 'demo-order-hold-active-001',
            holdToken: 'demo-active-hold-token-b1',
            expiresAt: $now->addMinutes(10),
            now: $now,
        );

        $this->createHeldSeatWithOrder(
            eventId: $eventId,
            eventSeatId: $inv['event_seat_ids']['B2'],
            buyerUserId: $users['customer_b']->id,
            orderStatus: OrderStatus::Pending,
            idempotencyKey: 'demo-order-hold-expired-001',
            holdToken: 'demo-expired-hold-token-b2',
            expiresAt: $now->subMinutes(5),
            now: $now,
        );

        $voucherOrderId = $this->createHeldSeatWithOrder(
            eventId: $eventId,
            eventSeatId: $inv['event_seat_ids']['B3'],
            buyerUserId: $users['customer_b']->id,
            orderStatus: OrderStatus::AwaitingVoucher,
            idempotencyKey: 'demo-order-voucher-001',
            holdToken: 'demo-voucher-hold-token-b3',
            expiresAt: $now->addHours(24),
            now: $now,
        );

        $voucherPaymentId = (int) DB::table('payments')->insertGetId([
            'order_id' => $voucherOrderId,
            'gateway_adapter' => 'voucher',
            'currency' => 'SYP',
            'amount' => '50000.00',
            'status' => 'initiated',
            'idempotency_key' => 'demo-pay-voucher-001',
            'provider_ref' => null,
            'confirmed_at' => null,
            'reconciled_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('payment_vouchers')->insert([
            'payment_id' => $voucherPaymentId,
            'voucher_code' => 'TZ-VOUCH-2026-001',
            'confirmed_by_agent_user_id' => null,
            'expires_at' => $now->addHours(24),
            'redeemed_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function createHeldSeatWithOrder(
        int $eventId,
        int $eventSeatId,
        int $buyerUserId,
        OrderStatus $orderStatus,
        string $idempotencyKey,
        string $holdToken,
        CarbonImmutable $expiresAt,
        CarbonImmutable $now,
    ): int {
        DB::table('event_seats')->where('id', $eventSeatId)->update([
            'status' => EventSeatStatus::Held->value,
            'held_by_user_id' => $buyerUserId,
            'hold_token' => $holdToken,
            'hold_expires_at' => $expiresAt,
            'version' => 2,
            'updated_at' => $now,
        ]);

        $orderId = (int) DB::table('orders')->insertGetId([
            'buyer_user_id' => $buyerUserId,
            'event_id' => $eventId,
            'order_type' => OrderType::Primary->value,
            'status' => $orderStatus->value,
            'currency' => 'SYP',
            'total_amount' => '50000.00',
            'platform_fee' => '5000.00',
            'idempotency_key' => $idempotencyKey,
            'hold_token' => $holdToken,
            'expires_at' => $expiresAt,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('order_items')->insert([
            'order_id' => $orderId,
            'event_seat_id' => $eventSeatId,
            'resale_listing_id' => null,
            'recipient_user_id' => null,
            'unit_price' => '50000.00',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $orderId;
    }
}
