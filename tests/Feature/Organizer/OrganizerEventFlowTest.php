<?php
// tests/Feature/Organizer/OrganizerEventFlowTest.php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

it('allows organizer to create a draft event, publish with layout snapshot, generate seats, and blocks double-publish', function (): void {
    $organizer = User::factory()->create(['role' => UserRole::Organizer]);
    $category = Category::factory()->create();
    $venue = Venue::factory()->create(['city' => 'Damascus']);

    $layoutId = DB::table('venue_layouts')->insertGetId([
        'venue_id' => $venue->id,
        'version' => 1,
        'schema_version' => 1,
        'layout_schema_json' => json_encode(['stage' => 'front'], JSON_THROW_ON_ERROR),
        'is_active' => true,
        'created_at' => CarbonImmutable::now('UTC'),
        'updated_at' => CarbonImmutable::now('UTC'),
    ]);

    DB::table('seats')->insert([
        ['venue_layout_id' => $layoutId, 'section_code' => 'VIP', 'row_label' => 'A', 'seat_index_in_row' => 1, 'seat_number' => 'A1', 'x_coord' => 1, 'y_coord' => 1],
        ['venue_layout_id' => $layoutId, 'section_code' => 'VIP', 'row_label' => 'A', 'seat_index_in_row' => 2, 'seat_number' => 'A2', 'x_coord' => 2, 'y_coord' => 1],
        ['venue_layout_id' => $layoutId, 'section_code' => 'MAIN', 'row_label' => 'B', 'seat_index_in_row' => 1, 'seat_number' => 'B1', 'x_coord' => 1, 'y_coord' => 2],
    ]);

    Sanctum::actingAs($organizer);

    // 1. Create Draft Event + Tiers (UC-EO05)
    $startsAt = CarbonImmutable::now('UTC')->addDays(15);
    $createRes = $this->postJson('/api/v1/organizer/events', [
        'venue_id' => $venue->id,
        'category_id' => $category->id,
        'title' => 'Damascus Symphony Night',
        'starts_at' => $startsAt->toIso8601String(),
        'doors_open_at' => $startsAt->subHour()->toIso8601String(),
        'max_resale_markup_ratio' => '1.30',
        'tiers' => [
            ['name' => 'VIP', 'price' => '100000.00', 'max_resale_price' => '120000.00', 'assigned_gate' => 'Gate-1'],
            ['name' => 'Main', 'price' => '50000.00', 'assigned_gate' => 'Gate-2'],
        ],
    ]);

    $createRes->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonCount(2, 'data.tiers');

    $eventId = (int) $createRes->json('data.id');
    $tiers = collect($createRes->json('data.tiers'))->keyBy('name');

    // 2. Reject layout belonging to another venue (F-01 guard)
    $otherVenue = Venue::factory()->create();
    $otherLayoutId = DB::table('venue_layouts')->insertGetId([
        'venue_id' => $otherVenue->id,
        'version' => 1,
        'schema_version' => 1,
        'layout_schema_json' => json_encode(['stage' => 'center'], JSON_THROW_ON_ERROR),
        'is_active' => true,
        'created_at' => CarbonImmutable::now('UTC'),
        'updated_at' => CarbonImmutable::now('UTC'),
    ]);

    $this->postJson("/api/v1/organizer/events/{$eventId}/publish", [
        'venue_layout_id' => $otherLayoutId,
        'section_tier_map' => ['VIP' => $tiers['VIP']['id'], 'MAIN' => $tiers['Main']['id']],
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'VENUE_LAYOUT_MISMATCH');

    // 3. Publish valid layout and instantiate 3 event_seats
    $publishRes = $this->postJson("/api/v1/organizer/events/{$eventId}/publish", [
        'venue_layout_id' => $layoutId,
        'section_tier_map' => ['VIP' => $tiers['VIP']['id'], 'MAIN' => $tiers['Main']['id']],
    ]);

    $publishRes->assertOk()
        ->assertJsonPath('data.status', 'published')
        ->assertJsonPath('data.venue_layout_id', $layoutId);

    $this->assertDatabaseCount('event_seats', 3);

    // 4. Re-publishing must fail with 409 InvalidStateTransitionException
    $this->postJson("/api/v1/organizer/events/{$eventId}/publish", [
        'venue_layout_id' => $layoutId,
        'section_tier_map' => ['VIP' => $tiers['VIP']['id'], 'MAIN' => $tiers['Main']['id']],
    ])->assertStatus(409)
        ->assertJsonPath('error.code', 'INVALID_STATE_TRANSITION');
});

it('computes organizer dashboard occupancy and ledger-derived net revenue while preventing IDOR', function (): void {
    $organizerA = User::factory()->create(['role' => UserRole::Organizer]);
    $organizerB = User::factory()->create(['role' => UserRole::Organizer]);
    $customer = User::factory()->create(['role' => UserRole::Customer]);

    $event = Event::factory()->create(['organizer_user_id' => $organizerA->id]);
    $tierId = DB::table('event_ticket_tiers')->insertGetId([
        'event_id' => $event->id,
        'name' => 'Gold',
        'currency' => 'SYP',
        'price' => '100.00',
        'assigned_gate' => 'Gate-A',
        'created_at' => CarbonImmutable::now('UTC'),
        'updated_at' => CarbonImmutable::now('UTC'),
    ]);

    $s1 = DB::table('seats')->insertGetId(['venue_layout_id' => $event->venue_layout_id, 'section_code' => 'G', 'row_label' => 'R1', 'seat_index_in_row' => 1, 'seat_number' => 'G1', 'x_coord' => 1, 'y_coord' => 1]);
    $s2 = DB::table('seats')->insertGetId(['venue_layout_id' => $event->venue_layout_id, 'section_code' => 'G', 'row_label' => 'R1', 'seat_index_in_row' => 2, 'seat_number' => 'G2', 'x_coord' => 2, 'y_coord' => 1]);

    // 1 sold seat + 1 expired hold (must count as available!)
    DB::table('event_seats')->insert([
        ['event_id' => $event->id, 'seat_id' => $s1, 'tier_id' => $tierId, 'row_label' => 'R1', 'seat_index_in_row' => 1, 'price' => '100.00', 'status' => 'sold', 'held_by_user_id' => null, 'hold_token' => null, 'hold_expires_at' => null, 'created_at' => CarbonImmutable::now('UTC'), 'updated_at' => CarbonImmutable::now('UTC')],
        ['event_id' => $event->id, 'seat_id' => $s2, 'tier_id' => $tierId, 'row_label' => 'R1', 'seat_index_in_row' => 2, 'price' => '100.00', 'status' => 'held', 'held_by_user_id' => $customer->id, 'hold_token' => 'exp-tok', 'hold_expires_at' => CarbonImmutable::now('UTC')->subMinute(), 'created_at' => CarbonImmutable::now('UTC'), 'updated_at' => CarbonImmutable::now('UTC')],
    ]);

    // Seed double-entry ledger: 90.00 credit to organizer, 10.00 debit reversal => 80.00 net
    $orderId = DB::table('orders')->insertGetId([
        'buyer_user_id' => $customer->id,
        'event_id' => $event->id,
        'order_type' => 'primary',
        'status' => 'paid',
        'currency' => 'SYP',
        'total_amount' => '100.00',
        'platform_fee' => '10.00',
        'idempotency_key' => 'ord-idem-1',
        'expires_at' => CarbonImmutable::now('UTC')->addMinutes(10),
        'created_at' => CarbonImmutable::now('UTC'),
        'updated_at' => CarbonImmutable::now('UTC'),
    ]);
    $orgAccId = DB::table('ledger_accounts')->insertGetId([
        'owner_user_id' => $organizerA->id,
        'owner_type' => 'organizer',
        'account_type' => 'organizer',
        'currency' => 'SYP',
        'created_at' => CarbonImmutable::now('UTC'),
        'updated_at' => CarbonImmutable::now('UTC'),
    ]);
    $txId = DB::table('ledger_transactions')->insertGetId([
        'order_id' => $orderId,
        'tx_type' => 'primary_sale',
        'idempotency_key' => 'ltx-idem-1',
        'created_at' => CarbonImmutable::now('UTC'),
    ]);
    DB::table('ledger_entries')->insert([
        ['ledger_transaction_id' => $txId, 'account_id' => $orgAccId, 'direction' => 'credit', 'amount' => '90.00', 'created_at' => CarbonImmutable::now('UTC')],
        ['ledger_transaction_id' => $txId, 'account_id' => $orgAccId, 'direction' => 'debit', 'amount' => '10.00', 'created_at' => CarbonImmutable::now('UTC')],
    ]);

    // Organizer A sees accurate stats
    Sanctum::actingAs($organizerA);
    $this->getJson("/api/v1/organizer/events/{$event->id}/dashboard")
        ->assertOk()
        ->assertJsonPath('data.occupancy.total', 2)
        ->assertJsonPath('data.occupancy.sold', 1)
        ->assertJsonPath('data.occupancy.available', 1)
        ->assertJsonPath('data.occupancy.held', 0)
        ->assertJsonPath('data.occupancy.occupancy_percent', '50.00')
        ->assertJsonPath('data.financials.net_organizer_revenue', '80.00');

    // Organizer B is blocked by EventPolicy (IDOR prevention)
    Sanctum::actingAs($organizerB);
    $this->getJson("/api/v1/organizer/events/{$event->id}/dashboard")->assertForbidden();

    // Customer is blocked by role middleware
    Sanctum::actingAs($customer);
    $this->getJson("/api/v1/organizer/events/{$event->id}/dashboard")->assertForbidden();
});
