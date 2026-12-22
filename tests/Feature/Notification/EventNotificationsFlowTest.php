<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Jobs\QueueNewEventNotificationsJob;
use App\Models\Category;
use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

it('queues new-event notifications, lets organizer notify current ticket owners, and notifies holders on cancellation', function (): void {
    $now = CarbonImmutable::now('UTC');

    $organizer = User::factory()->create(['role' => UserRole::Organizer]);
    $buyer = User::factory()->create(['role' => UserRole::Customer]);
    $otherCustomer = User::factory()->create(['role' => UserRole::Customer]);

    $category = Category::factory()->create();
    $venue = Venue::factory()->create(['owner_user_id' => $organizer->id, 'total_capacity' => 50]);

    $layoutId = DB::table('venue_layouts')->insertGetId([
        'venue_id' => $venue->id,
        'version' => 1,
        'schema_version' => 1,
        'layout_schema_json' => json_encode(['stage' => 'north'], JSON_THROW_ON_ERROR),
        'is_active' => true,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $seatId = DB::table('seats')->insertGetId([
        'venue_layout_id' => $layoutId,
        'section_code' => 'A',
        'row_label' => 'R1',
        'seat_index_in_row' => 1,
        'seat_number' => 'A1',
        'x_coord' => 10.0,
        'y_coord' => 10.0,
        'quality_score' => '90.000',

    ]);

    $event = Event::factory()->create([
        'organizer_user_id' => $organizer->id,
        'venue_id' => $venue->id,
        'venue_layout_id' => $layoutId,
        'category_id' => $category->id,
        'title' => 'Damascus Opera Night',
        'status' => 'published',
    ]);

    $tierId = DB::table('event_ticket_tiers')->insertGetId([
        'event_id' => $event->id,
        'name' => 'VIP',
        'price' => '100000.00',
        'currency' => 'SYP',
        'assigned_gate' => 'Gate-1',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $eventSeatId = DB::table('event_seats')->insertGetId([
        'event_id' => $event->id,
        'seat_id' => $seatId,
        'tier_id' => $tierId,
        'row_label' => 'R1',
        'seat_index_in_row' => 1,
        'price' => '100000.00',
        'status' => 'sold',
        'version' => 2,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $orderId = DB::table('orders')->insertGetId([
        'buyer_user_id' => $buyer->id,
        'event_id' => $event->id,
        'order_type' => 'primary',
        'status' => 'paid',
        'currency' => 'SYP',
        'total_amount' => '100000.00',
        'platform_fee' => '5000.00',
        'idempotency_key' => 'notif-test-order-' . Str::uuid(),
        'expires_at' => $now->addMinutes(10),
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $kid = 'test-key-' . Str::random(8);
    DB::table('signing_keys')->insert([
        'kid' => $kid,
        'public_key' => base64_encode(random_bytes(32)),
        'status' => 'active',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    DB::table('tickets')->insert([
        'id' => (string) Str::uuid(),
        'event_id' => $event->id,
        'event_seat_id' => $eventSeatId,
        'owner_user_id' => $buyer->id,
        'current_order_id' => $orderId,
        'version' => 1,
        'status' => 'valid',
        'assigned_gate' => 'Gate-1',
        'kid' => $kid,
        'qr_signature' => base64_encode(random_bytes(64)),
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    // 1. New event broadcast job notifies all verified customers
    QueueNewEventNotificationsJob::dispatchSync($event->id, $event->title, $event->category_id, 'Damascus');

    // 2. Organizer sends custom announcement ONLY to current ticket holders (buyer, not otherCustomer)
    Sanctum::actingAs($organizer);
    $this->postJson("/api/v1/organizer/events/{$event->id}/notifications", [
        'title' => 'تذكير بفتح الأبواب',
        'body' => 'تُفتح أبواب دار الأوبرا الساعة 7:00 مساءً، يرجى تجهيز رمز QR.',
    ])->assertAccepted()->assertJsonPath('data.recipients_count', 1);

    // 3. Organizer cancels event -> status becomes cancelled & buyer receives event_cancelled notification
    $this->postJson("/api/v1/organizer/events/{$event->id}/cancel", [
        'reason' => 'ظروف جوية طارئة تستدعي إلغاء العرض.',
    ])->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.notified_ticket_holders', 1);

    // 4. Buyer sees all 3 notifications (event_published, organizer_announcement, event_cancelled) & marks one read
    Sanctum::actingAs($buyer);
    $list = $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(3, 'data');
    $firstId = (int) $list->json('data.0.id');
    $this->patchJson("/api/v1/notifications/{$firstId}/read")->assertOk();

    // Other customer (without ticket) received ONLY event_published (1 notification)
    Sanctum::actingAs($otherCustomer);
    $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'data');
});
