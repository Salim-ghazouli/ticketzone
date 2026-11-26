<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use Laravel\Sanctum\Sanctum;

it('allows admin to change user role, blocks self-change, and blocks non-admins', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $organizer = User::factory()->create(['role' => UserRole::Organizer]);
    $customer = User::factory()->create(['role' => UserRole::Customer]);

    // Non-admin must be blocked
    Sanctum::actingAs($organizer);
    $this->patchJson("/api/v1/admin/users/{$customer->id}/role", ['role' => 'organizer'])
        ->assertForbidden();

    // Admin cannot change their own role
    Sanctum::actingAs($admin);
    $this->patchJson("/api/v1/admin/users/{$admin->id}/role", ['role' => 'customer'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'SELF_ROLE_CHANGE_FORBIDDEN');

    // Admin promotes customer to organizer
    $this->patchJson("/api/v1/admin/users/{$customer->id}/role", ['role' => 'organizer'])
        ->assertOk()
        ->assertJsonPath('data.role', 'organizer');

    $this->assertDatabaseHas('users', ['id' => $customer->id, 'role' => 'organizer']);
    $this->assertDatabaseHas('audit_logs', [
        'actor_user_id' => $admin->id,
        'action' => 'user_role_updated',
        'entity_id' => (string) $customer->id,
    ]);
});

it('allows admin to create, update, and delete categories while blocking deletion if in use', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $customer = User::factory()->create(['role' => UserRole::Customer]);

    // Non-admin blocked
    Sanctum::actingAs($customer);
    $this->postJson('/api/v1/admin/categories', ['name' => 'Music', 'slug' => 'music'])
        ->assertForbidden();

    Sanctum::actingAs($admin);

    // Create
    $createRes = $this->postJson('/api/v1/admin/categories', [
        'name' => 'Concerts',
        'slug' => 'concerts',
    ])->assertCreated();

    $categoryId = (int) $createRes->json('data.id');

    // Update
    $this->patchJson("/api/v1/admin/categories/{$categoryId}", [
        'name' => 'Live Concerts',
    ])->assertOk()
        ->assertJsonPath('data.name', 'Live Concerts');

    // Delete unused category succeeds
    $this->deleteJson("/api/v1/admin/categories/{$categoryId}")->assertOk();
    $this->assertDatabaseMissing('categories', ['id' => $categoryId]);

    // Deleting a category linked to an event must fail
    $usedCategory = Category::factory()->create();
    Event::factory()->create(['category_id' => $usedCategory->id]);

    $this->deleteJson("/api/v1/admin/categories/{$usedCategory->id}")
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'CATEGORY_IN_USE');
});

it('allows admin to create, update, and delete venues while blocking deletion if in use', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    Sanctum::actingAs($admin);

    // Create
    $createRes = $this->postJson('/api/v1/admin/venues', [
        'name' => 'Damascus Opera House',
        'city' => 'Damascus',
        'address' => 'Umayyad Square, Damascus',
        'total_capacity' => 1300,
    ])->assertCreated();

    $venueId = (int) $createRes->json('data.id');

    // Update
    $this->patchJson("/api/v1/admin/venues/{$venueId}", [
        'name' => 'Dar Al-Assad for Culture and Arts',
    ])->assertOk()
        ->assertJsonPath('data.name', 'Dar Al-Assad for Culture and Arts');

    // Delete unused venue succeeds
    $this->deleteJson("/api/v1/admin/venues/{$venueId}")->assertOk();
    $this->assertDatabaseMissing('venues', ['id' => $venueId]);

    // Deleting a venue linked to an event must fail
    $usedVenue = Venue::factory()->create();
    Event::factory()->create(['venue_id' => $usedVenue->id]);

    $this->deleteJson("/api/v1/admin/venues/{$usedVenue->id}")
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VENUE_IN_USE');
});
