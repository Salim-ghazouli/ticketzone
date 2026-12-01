<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\EventTicketTier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use App\Enums\UserRole;

it('suggests highest quality contiguous seats that avoid creating orphans and enforces UC-C15 during hold', function (): void {
    $event = Event::factory()->create(['max_holds_per_user' => 6]);
    $tier = EventTicketTier::factory()->create([
        'event_id' => $event->id,
        'name' => 'VIP',
        'price' => '50000.00',
        'currency' => 'SYP',
    ]);

    // Row A has 4 seats: center seats (A2, A3) have 99.000 quality, edges (A1, A4) have 85.000.
    // Picking [A2, A3] would leave A1 and A4 orphaned, so UC-C14 must prefer [A1, A2] or [A3, A4]!
    $scores = [1 => '85.000', 2 => '99.000', 3 => '99.000', 4 => '85.000'];
    $eventSeatIds = [];

    foreach ($scores as $index => $score) {
        $seatId = DB::table('seats')->insertGetId([
            'venue_layout_id' => $event->venue_layout_id,
            'section_code' => 'VIP',
            'row_label' => 'A',
            'seat_index_in_row' => $index,
            'seat_number' => 'A' . $index,
            'x_coord' => (float) ($index * 40),
            'y_coord' => 50.0,
            'quality_score' => $score,
        ]);

        $eventSeatIds[$index] = DB::table('event_seats')->insertGetId([
            'event_id' => $event->id,
            'seat_id' => $seatId,
            'tier_id' => $tier->id,
            'row_label' => 'A',
            'seat_index_in_row' => $index,
            'price' => '50000.00',
            'status' => 'available',
            'version' => 1,
            'created_at' => CarbonImmutable::now('UTC'),
            'updated_at' => CarbonImmutable::now('UTC'),
        ]);
    }

    // 1. UC-C14: Suggest 2 best seats -> avoids orphan by recommending [A1, A2] (avg 92.000)
    $suggestRes = $this->getJson("/api/v1/events/{$event->id}/seats/suggest?tier_id={$tier->id}&seat_count=2");
    $suggestRes->assertOk()
        ->assertJsonPath('data.avoids_orphan_seat', true)
        ->assertJsonPath('data.average_quality_score', '92.000')
        ->assertJsonPath('data.total_price', '100000.00')
        ->assertJsonPath('data.seats.0.event_seat_id', $eventSeatIds[1])
        ->assertJsonPath('data.seats.1.event_seat_id', $eventSeatIds[2]);

    // 2. UC-C15: Manually trying to hold [A2, A3] is rejected with 422 + shift suggestion
    $customer = User::factory()->create();
    Sanctum::actingAs($customer);

    $orphanRes = $this->withHeader('Idempotency-Key', 'orphan-test-001')
        ->postJson("/api/v1/events/{$event->id}/holds", [
            'event_seat_ids' => [$eventSeatIds[2], $eventSeatIds[3]],
        ]);

    $orphanRes->assertStatus(422)
        ->assertJsonPath('error.code', 'ORPHAN_SEAT_VIOLATION')
        ->assertJsonPath('error.details.suggested_event_seat_ids', [$eventSeatIds[1], $eventSeatIds[2]]);

    // 3. Holding the suggested [A1, A2] succeeds cleanly
    $this->withHeader('Idempotency-Key', 'orphan-test-002')
        ->postJson("/api/v1/events/{$event->id}/holds", [
            'event_seat_ids' => [$eventSeatIds[1], $eventSeatIds[2]],
        ])->assertCreated();
});
it('allows organizer to disable anti_orphan_enabled per event so center seats are suggested and holdable', function (): void {
    $organizer = User::factory()->create(['role' => UserRole::Organizer]);
    $otherUser = User::factory()->create();
    $event = Event::factory()->create([
        'organizer_user_id' => $organizer->id,
        'max_holds_per_user' => 6,
        'anti_orphan_enabled' => true,
    ]);
    $tier = EventTicketTier::factory()->create([
        'event_id' => $event->id,
        'price' => '50000.00',
        'currency' => 'SYP',
    ]);

    $scores = [1 => '85.000', 2 => '99.000', 3 => '99.000', 4 => '85.000'];
    $eventSeatIds = [];
    foreach ($scores as $index => $score) {
        $seatId = DB::table('seats')->insertGetId([
            'venue_layout_id' => $event->venue_layout_id,
            'section_code' => 'VIP',
            'row_label' => 'A',
            'seat_index_in_row' => $index,
            'seat_number' => 'A' . $index,
            'x_coord' => (float) ($index * 40),
            'y_coord' => 50.0,
            'quality_score' => $score,
        ]);
        $eventSeatIds[$index] = DB::table('event_seats')->insertGetId([
            'event_id' => $event->id,
            'seat_id' => $seatId,
            'tier_id' => $tier->id,
            'row_label' => 'A',
            'seat_index_in_row' => $index,
            'price' => '50000.00',
            'status' => 'available',
            'version' => 1,
            'created_at' => CarbonImmutable::now('UTC'),
            'updated_at' => CarbonImmutable::now('UTC'),
        ]);
    }

    // Non-owner cannot toggle
    Sanctum::actingAs($otherUser);
    $this->patchJson("/api/v1/organizer/events/{$event->id}/anti-orphan", [
        'anti_orphan_enabled' => false,
    ])->assertForbidden();

    // Organizer disables anti-orphan rule on this event
    Sanctum::actingAs($organizer);
    $this->patchJson("/api/v1/organizer/events/{$event->id}/anti-orphan", [
        'anti_orphan_enabled' => false,
    ])->assertOk()->assertJsonPath('data.anti_orphan_enabled', false);

    // Suggest now returns highest score [A2, A3] (99.000) directly
    $this->getJson("/api/v1/events/{$event->id}/seats/suggest?tier_id={$tier->id}&seat_count=2")
        ->assertOk()
        ->assertJsonPath('data.average_quality_score', '99.000')
        ->assertJsonPath('data.seats.0.event_seat_id', $eventSeatIds[2])
        ->assertJsonPath('data.seats.1.event_seat_id', $eventSeatIds[3]);

    // Customer can now hold [A2, A3] without 422
    Sanctum::actingAs($otherUser);
    $this->withHeader('Idempotency-Key', 'anti-orphan-off-001')
        ->postJson("/api/v1/events/{$event->id}/holds", [
            'event_seat_ids' => [$eventSeatIds[2], $eventSeatIds[3]],
        ])->assertCreated();
});
