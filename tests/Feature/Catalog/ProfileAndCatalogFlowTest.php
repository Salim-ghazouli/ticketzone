<?php
// tests/Feature/Catalog/ProfileAndCatalogFlowTest.php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Event;
use App\Models\EventTicketTier;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

it('views and updates authenticated customer profile preferences idempotently while blocking phone changes', function (): void {
    $category = Category::factory()->create();
    $user = User::factory()->create(['name' => 'Old Name']);
    Sanctum::actingAs($user);

    // Rejects prohibited phone mutation attempt
    $this->patchJson('/api/v1/profile', [
        'phone' => '+963999888777',
    ])->assertStatus(422);

    $payload = [
        'name' => 'Mohammed Alghazouli',
        'preferences' => [
            'favorite_category_ids' => [$category->id],
            'preferred_city' => 'Damascus',
            'max_ticket_price' => '60000.00',
        ],
    ];

    $this->patchJson('/api/v1/profile', $payload)
        ->assertOk()
        ->assertJsonPath('data.name', 'Mohammed Alghazouli')
        ->assertJsonPath('data.preferences.preferred_city', 'Damascus')
        ->assertJsonPath('data.preferences_schema_version', 1);

    // Repeating identical PATCH succeeds without throwing false 0-affected-rows conflict
    $this->patchJson('/api/v1/profile', $payload)->assertOk();

    $this->assertDatabaseCount('audit_logs', 1);
});

it('ranks events by rule-based preferences for authenticated users and popularity for cold-start guests', function (): void {
    $musicCategory = Category::factory()->create(['name' => 'Music', 'slug' => 'music']);
    $theaterCategory = Category::factory()->create(['name' => 'Theater', 'slug' => 'theater']);

    $damascusVenue = Venue::factory()->create(['city' => 'Damascus']);
    $homsVenue = Venue::factory()->create(['city' => 'Homs']);

    // Event A: Homs + Theater, but has 1 sold seat (most popular for cold-start guests)
    $popularEvent = Event::factory()->create([
        'venue_id' => $homsVenue->id,
        'category_id' => $theaterCategory->id,
        'title' => 'Popular Homs Play',
    ]);
    $popularTier = EventTicketTier::factory()->create(['event_id' => $popularEvent->id, 'price' => '90000.00']);
    $seatId = DB::table('seats')->insertGetId([
        'venue_layout_id' => $popularEvent->venue_layout_id,
        'section_code' => 'A',
        'row_label' => 'R1',
        'seat_index_in_row' => 1,
        'seat_number' => 'A1',
        'x_coord' => 10,
        'y_coord' => 20,
    ]);
    DB::table('event_seats')->insert([
        'event_id' => $popularEvent->id,
        'seat_id' => $seatId,
        'tier_id' => $popularTier->id,
        'row_label' => 'R1',
        'seat_index_in_row' => 1,
        'price' => '90000.00',
        'status' => 'sold',
        'created_at' => CarbonImmutable::now('UTC'),
        'updated_at' => CarbonImmutable::now('UTC'),
    ]);

    // Event B: Damascus + Music + 45000.00 (matches all 3 user preference rules, 0 sold seats)
    $matchedEvent = Event::factory()->create([
        'venue_id' => $damascusVenue->id,
        'category_id' => $musicCategory->id,
        'title' => 'Damascus Jazz Night',
    ]);
    EventTicketTier::factory()->create(['event_id' => $matchedEvent->id, 'price' => '45000.00']);

    // Hidden draft event must never leak into public listing
    Event::factory()->draft()->create(['title' => 'Secret Draft']);

    // 1. Cold-Start Guest receives Popularity-first ordering (Event A first)
    $guestResponse = $this->getJson('/api/v1/events');
    $guestResponse->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $popularEvent->id);

    // 2. Authenticated user with preferences receives Rule-Based ordering (Event B first)
    $customer = User::factory()->create([
        'preferences_json' => [
            'favorite_category_ids' => [$musicCategory->id],
            'preferred_city' => 'Damascus',
            'max_ticket_price' => '50000.00',
        ],
    ]);
    Sanctum::actingAs($customer);

    $userResponse = $this->getJson('/api/v1/events');
    $userResponse->assertOk()
        ->assertJsonPath('data.0.id', $matchedEvent->id);
});

it('shows event details with BCMath resale price caps, counts lazy-expired holds as available, and hides drafts', function (): void {
    $event = Event::factory()->create(['max_resale_markup_ratio' => '1.25', 'resale_allowed' => true]);
    $vipTier = EventTicketTier::factory()->create([
        'event_id' => $event->id,
        'name' => 'VIP',
        'price' => '100000.00',
        'max_resale_price' => '115000.00', // Explicit tier override wins over 1.25x
    ]);
    $regularTier = EventTicketTier::factory()->create([
        'event_id' => $event->id,
        'name' => 'Regular',
        'price' => '40000.00',
        'max_resale_price' => null, // Falls back to 40000.00 * 1.25 = 50000.00
    ]);

    $holder = User::factory()->create();
    $s1 = DB::table('seats')->insertGetId([
        'venue_layout_id' => $event->venue_layout_id,
        'section_code' => 'V',
        'row_label' => 'A',
        'seat_index_in_row' => 1,
        'seat_number' => 'V1',
        'x_coord' => 1,
        'y_coord' => 1,
    ]);

    // Expired hold must be counted as available lazily before cron cleanup runs
    DB::table('event_seats')->insert([
        'event_id' => $event->id,
        'seat_id' => $s1,
        'tier_id' => $vipTier->id,
        'row_label' => 'A',
        'seat_index_in_row' => 1,
        'price' => '100000.00',
        'status' => 'held',
        'held_by_user_id' => $holder->id,
        'hold_token' => 'expired-token',
        'hold_expires_at' => CarbonImmutable::now('UTC')->subMinute(),
        'created_at' => CarbonImmutable::now('UTC'),
        'updated_at' => CarbonImmutable::now('UTC'),
    ]);

    $this->getJson("/api/v1/events/{$event->id}")
        ->assertOk()
        ->assertJsonPath('data.ticket_tiers.0.name', 'Regular')
        ->assertJsonPath('data.ticket_tiers.0.effective_max_resale_price', '50000.00')
        ->assertJsonPath('data.ticket_tiers.1.name', 'VIP')
        ->assertJsonPath('data.ticket_tiers.1.effective_max_resale_price', '115000.00')
        ->assertJsonPath('data.ticket_tiers.1.available_seats_count', 1);

    $draft = Event::factory()->draft()->create();
    $this->getJson("/api/v1/events/{$draft->id}")
        ->assertNotFound()
        ->assertJsonPath('error.code', 'EVENT_NOT_FOUND');
});
it('lists available event categories for catalog filtering (UC-C07)', function (): void {
    Category::factory()->create(['name' => 'Music', 'slug' => 'music']);
    Category::factory()->create(['name' => 'Theater', 'slug' => 'theater']);

    $response = $this->getJson('/api/v1/categories');

    $response->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonFragment(['slug' => 'music'])
        ->assertJsonFragment(['slug' => 'theater']);
});
