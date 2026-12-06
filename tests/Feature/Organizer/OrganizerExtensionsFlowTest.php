<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use Laravel\Sanctum\Sanctum;

it('lists organizer events with status counts, builds versioned venue layouts, updates full settings, and exports CSV safely', function (): void {
    $organizerA = User::factory()->create(['role' => UserRole::Organizer]);
    $organizerB = User::factory()->create(['role' => UserRole::Organizer]);
    $venue = Venue::factory()->create(['city' => 'Damascus', 'total_capacity' => 50]);

    // 1. Public venues list
    $this->getJson('/api/v1/venues?city=Damascus')->assertOk()->assertJsonCount(1, 'data');

    // 2. Organizer A creates versioned layout (v1) with restaurant table seats (T1)
    Sanctum::actingAs($organizerA);
    $layoutRes = $this->postJson("/api/v1/organizer/venues/{$venue->id}/layouts", [
        'layout_schema_json' => ['type' => 'restaurant', 'tables' => [['id' => 'T1', 'x' => 100, 'y' => 100]]],
        'seats' => [
            ['section_code' => 'VIP', 'row_label' => 'T1', 'seat_index_in_row' => 1, 'seat_number' => 'T1-1', 'x_coord' => 90, 'y_coord' => 90, 'quality_score' => '95.000'],
            ['section_code' => 'VIP', 'row_label' => 'T1', 'seat_index_in_row' => 2, 'seat_number' => 'T1-2', 'x_coord' => 110, 'y_coord' => 90, 'quality_score' => '95.000'],
        ],
    ]);

    $layoutRes->assertCreated()
        ->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.seats_count', 2)
        ->assertJsonPath('data.section_codes.0', 'VIP');

    $layoutId = (int) $layoutRes->json('data.id');

    // Rejects duplicate seat coordinates
    $this->postJson("/api/v1/organizer/venues/{$venue->id}/layouts", [
        'layout_schema_json' => ['stage' => 'north'],
        'seats' => [
            ['section_code' => 'VIP', 'row_label' => 'A', 'seat_index_in_row' => 1, 'seat_number' => 'A1', 'x_coord' => 10, 'y_coord' => 10],
            ['section_code' => 'VIP', 'row_label' => 'A', 'seat_index_in_row' => 1, 'seat_number' => 'A1', 'x_coord' => 20, 'y_coord' => 10],
        ],
    ])->assertStatus(422)->assertJsonPath('error.code', 'DUPLICATE_SEAT_COORDINATE');

    // Create events linked to the created layout so EventFactory doesn't duplicate version 1
    $published = Event::factory()->create([
        'organizer_user_id' => $organizerA->id,
        'venue_id' => $venue->id,
        'venue_layout_id' => $layoutId,
        'title' => 'Damascus Jazz',
    ]);
    Event::factory()->draft()->create([
        'organizer_user_id' => $organizerA->id,
        'venue_id' => $venue->id,
        'venue_layout_id' => $layoutId,
        'title' => 'Spring Draft',
    ]);
    Event::factory()->create([
        'organizer_user_id' => $organizerB->id,
        'venue_id' => $venue->id,
        'venue_layout_id' => $layoutId,
        'title' => 'Other Org Event',
    ]);

    // 3. Organizer A sees ONLY their 2 events (1 published, 1 draft) — IDOR scoped
    $this->getJson('/api/v1/organizer/events')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('counts.all', 2)
        ->assertJsonPath('counts.published', 1)
        ->assertJsonPath('counts.draft', 1);

    // 4. Update all 5 settings atomically
    $this->patchJson("/api/v1/organizer/events/{$published->id}/settings", [
        'anti_orphan_enabled' => false,
        'max_holds_per_user' => 8,
        'resale_allowed' => true,
        'max_resale_markup_ratio' => '1.50',
        'resale_cutoff_minutes' => 90,
    ])->assertOk()
        ->assertJsonPath('data.max_holds_per_user', 8)
        ->assertJsonPath('data.max_resale_markup_ratio', '1.50')
        ->assertJsonPath('data.resale_cutoff_minutes', 90);

    // 5. Filtered tickets list includes summary + CSV export returns text/csv
    $this->getJson("/api/v1/organizer/events/{$published->id}/tickets")
        ->assertOk()
        ->assertJsonStructure(['data', 'summary' => ['total_issued', 'inside_venue_used', 'listed_for_resale', 'active_held_seats']]);

    $this->get("/api/v1/organizer/events/{$published->id}/tickets/export")
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
});
