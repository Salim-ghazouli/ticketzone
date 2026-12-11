<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Event;
use App\Models\EventGateStaff;
use App\Models\EventTicketTier;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

it('covers admin users list, categories events_count, gate assigned events, my waitlist/resale, layout update/delete, and whole-table booking rule', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'name' => 'Root Admin']);
    $organizer = User::factory()->create(['role' => UserRole::Organizer]);
    $staff = User::factory()->create(['role' => UserRole::GateStaff, 'name' => 'Khaled Diab']);
    $customer = User::factory()->create(['role' => UserRole::Customer, 'name' => 'Samer Halabi']);

    // 1. Admin Users List + Search + Role Filter
    Sanctum::actingAs($admin);
    $this->getJson('/api/v1/admin/users?q=Khaled&role=gate_staff')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $staff->id);

    // 2. Categories include events_count
    $cat = Category::factory()->create(['name' => 'Jazz', 'slug' => 'jazz-live']);
    $venue = Venue::factory()->create(['total_capacity' => 40]);

    // 3. Layout Create -> Update -> Delete (unused) AND 409 LAYOUT_IN_USE (used)
    Sanctum::actingAs($organizer);
    $layoutRes = $this->postJson("/api/v1/organizer/venues/{$venue->id}/layouts", [
        'schema_version' => 2,
        'layout_schema_json' => [
            'venue_type' => 'restaurant',
            'zones' => [['code' => 'Z1', 'floor' => 1, 'sale_mode' => 'table']],
        ],
        'seats' => [
            ['section_code' => 'Z1', 'row_label' => 'T1', 'seat_index_in_row' => 1, 'seat_number' => 'T1-1', 'x_coord' => 10, 'y_coord' => 10],
            ['section_code' => 'Z1', 'row_label' => 'T1', 'seat_index_in_row' => 2, 'seat_number' => 'T1-2', 'x_coord' => 20, 'y_coord' => 10],
        ],
    ])->assertCreated();

    $layoutId = (int) $layoutRes->json('data.id');

    // Organizer alias GET works
    $this->getJson("/api/v1/organizer/venues/{$venue->id}/layouts")->assertOk()->assertJsonCount(1, 'data');

    // PUT unused layout succeeds
    $this->putJson("/api/v1/organizer/layouts/{$layoutId}", [
        'schema_version' => 2,
        'layout_schema_json' => [
            'venue_type' => 'restaurant',
            'zones' => [['code' => 'Z1', 'floor' => 1, 'sale_mode' => 'table']],
        ],
        'seats' => [
            ['section_code' => 'Z1', 'row_label' => 'T1', 'seat_index_in_row' => 1, 'seat_number' => 'T1-1', 'x_coord' => 15, 'y_coord' => 15],
            ['section_code' => 'Z1', 'row_label' => 'T1', 'seat_index_in_row' => 2, 'seat_number' => 'T1-2', 'x_coord' => 25, 'y_coord' => 15],
        ],
    ])->assertOk()->assertJsonPath('data.seats_count', 2);

    // Create a second throwaway layout and delete it cleanly
    $unusedId = (int) $this->postJson("/api/v1/organizer/venues/{$venue->id}/layouts", [
        'layout_schema_json' => ['stage' => 'north'],
        'seats' => [['section_code' => 'A', 'row_label' => 'R1', 'seat_index_in_row' => 1, 'seat_number' => 'A1', 'x_coord' => 1, 'y_coord' => 1]],
    ])->assertCreated()->json('data.id');

    $this->deleteJson("/api/v1/organizer/layouts/{$unusedId}")->assertOk();

    // Link layoutId to a published event -> PUT & DELETE must now return 409 LAYOUT_IN_USE
    $event = Event::factory()->create([
        'organizer_user_id' => $organizer->id,
        'venue_id' => $venue->id,
        'venue_layout_id' => $layoutId,
        'category_id' => $cat->id,
        'anti_orphan_enabled' => false,
        'layout_snapshot_json' => [
            'venue_type' => 'restaurant',
            'zones' => [['code' => 'Z1', 'floor' => 1, 'sale_mode' => 'table']],
        ],
    ]);

    $this->putJson("/api/v1/organizer/layouts/{$layoutId}", [
        'layout_schema_json' => ['x' => 1],
        'seats' => [['section_code' => 'Z1', 'row_label' => 'T1', 'seat_index_in_row' => 1, 'seat_number' => 'T1-1', 'x_coord' => 1, 'y_coord' => 1]],
    ])->assertStatus(409)->assertJsonPath('error.code', 'LAYOUT_IN_USE');

    $this->deleteJson("/api/v1/organizer/layouts/{$layoutId}")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'LAYOUT_IN_USE');

    // Verify category events_count === 1
    $this->getJson('/api/v1/categories')
        ->assertOk()
        ->assertJsonFragment(['id' => $cat->id, 'events_count' => 1]);

    // 4. Whole-table booking rule (422 TABLE_MUST_BE_BOOKED_WHOLE) + seat map floor/table_code/sale_mode
    $tier = EventTicketTier::factory()->create(['event_id' => $event->id, 'price' => '150000.00', 'currency' => 'SYP']);
    $seatIds = DB::table('seats')->where('venue_layout_id', $layoutId)->orderBy('seat_index_in_row')->pluck('id')->all();
    $es1 = DB::table('event_seats')->insertGetId([
        'event_id' => $event->id, 'seat_id' => $seatIds[0], 'tier_id' => $tier->id,
        'row_label' => 'T1', 'seat_index_in_row' => 1, 'price' => '150000.00',
        'status' => 'available', 'version' => 1, 'created_at' => CarbonImmutable::now('UTC'), 'updated_at' => CarbonImmutable::now('UTC'),
    ]);
    $es2 = DB::table('event_seats')->insertGetId([
        'event_id' => $event->id, 'seat_id' => $seatIds[1], 'tier_id' => $tier->id,
        'row_label' => 'T1', 'seat_index_in_row' => 2, 'price' => '150000.00',
        'status' => 'available', 'version' => 1, 'created_at' => CarbonImmutable::now('UTC'), 'updated_at' => CarbonImmutable::now('UTC'),
    ]);

    $this->getJson("/api/v1/events/{$event->id}/seats")
        ->assertOk()
        ->assertJsonPath('data.seats.0.floor', 1)
        ->assertJsonPath('data.seats.0.table_code', 'T1')
        ->assertJsonPath('data.seats.0.sale_mode', 'table');

    Sanctum::actingAs($customer);
    // Booking only 1 of 2 seats on table T1 -> rejected with 422 TABLE_MUST_BE_BOOKED_WHOLE
    $this->withHeader('Idempotency-Key', 'table-partial-001')
        ->postJson("/api/v1/events/{$event->id}/holds", ['event_seat_ids' => [$es1]])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'TABLE_MUST_BE_BOOKED_WHOLE')
        ->assertJsonPath('error.details.table_code', 'T1');

    // Booking full table [es1, es2] -> 201 Created
    $this->withHeader('Idempotency-Key', 'table-whole-001')
        ->postJson("/api/v1/events/{$event->id}/holds", ['event_seat_ids' => [$es1, $es2]])
        ->assertCreated();

    // 5. Gate Staff Assigned Events (GET /api/v1/gate/events)
    EventGateStaff::query()->create([
        'event_id' => $event->id,
        'staff_user_id' => $staff->id,
        'assigned_by_user_id' => $organizer->id,
        'assigned_gate' => 'Gate-VIP',
    ]);

    Sanctum::actingAs($staff);
    $this->getJson('/api/v1/gate/events')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.event_id', $event->id)
        ->assertJsonPath('data.0.assigned_gate', 'Gate-VIP');

    // 6. My Waitlist & My Resale Listings return clean paginated envelopes
    Sanctum::actingAs($customer);
    $this->getJson('/api/v1/waitlist/mine')->assertOk()->assertJsonStructure(['data', 'links', 'meta']);
    $this->getJson('/api/v1/resale/listings/mine')->assertOk()->assertJsonStructure(['data', 'links', 'meta']);
});
