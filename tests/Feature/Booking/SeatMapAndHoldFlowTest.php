<?php

declare(strict_types=1);

use App\Jobs\Booking\ReleaseExpiredHoldsJob;
use App\Models\Event;
use App\Models\EventTicketTier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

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
