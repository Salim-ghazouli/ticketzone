<?php

declare(strict_types=1);

use App\Exceptions\Domain\SeatUnavailableException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Route::get('/api/_test/seat-conflict', static function (): never {
        throw SeatUnavailableException::forSeats([42, 43]);
    });
});

it('renders domain exceptions with standardized JSON envelope and security headers', function (): void {
    $response = $this->getJson('/api/_test/seat-conflict');

    $response->assertStatus(409)
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertJsonPath('error.code', 'SEAT_UNAVAILABLE')
        ->assertJsonPath('error.details.event_seat_ids', [42, 43])
        ->assertJsonStructure(['error' => ['code', 'message', 'details'], 'meta' => ['request_id']]);
});

it('enforces F-01 composite foreign key by rejecting mismatched venue and layout in MySQL', function (): void {
    $ownerId = DB::table('users')->insertGetId([
        'name' => 'Venue Owner',
        'phone' => '+963900000001',
        'password_hash' => 'hashed',
        'role' => 'venue_owner',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $categoryId = DB::table('categories')->insertGetId([
        'name' => 'Concerts',
        'slug' => 'concerts',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $venueA = DB::table('venues')->insertGetId([
        'owner_user_id' => $ownerId,
        'name' => 'Damascus Opera House',
        'city' => 'Damascus',
        'total_capacity' => 500,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $venueB = DB::table('venues')->insertGetId([
        'owner_user_id' => $ownerId,
        'name' => 'Al-Hamra Theater',
        'city' => 'Damascus',
        'total_capacity' => 300,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $layoutBelongingToVenueB = DB::table('venue_layouts')->insertGetId([
        'venue_id' => $venueB,
        'version' => 1,
        'layout_schema_json' => json_encode(['stage' => 'front'], JSON_THROW_ON_ERROR),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(static fn() => DB::table('events')->insert([
        'organizer_user_id' => $ownerId,
        'venue_id' => $venueA,
        'venue_layout_id' => $layoutBelongingToVenueB,
        'category_id' => $categoryId,
        'title' => 'Mismatched Event',
        'starts_at' => now()->addDays(10),
        'doors_open_at' => now()->addDays(10)->subHour(),
        'status' => 'published',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});
