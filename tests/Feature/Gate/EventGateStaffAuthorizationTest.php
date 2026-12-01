<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Event;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;


beforeEach(function (): void {
    Storage::fake('local');
    $kp = sodium_crypto_sign_keypair();
    config()->set('ticketzone.signing.active_kid', 'tz-staff-auth-v1');
    config()->set('ticketzone.signing.private_key_base64', base64_encode(sodium_crypto_sign_secretkey($kp)));
    config()->set('ticketzone.signing.public_key_base64', base64_encode(sodium_crypto_sign_publickey($kp)));
});

it('blocks unassigned gate_staff, enforces authoritative assigned_gate, and cascades device revocation on removal', function (): void {
    $organizer = User::factory()->create(['role' => UserRole::Organizer]);
    $otherOrganizer = User::factory()->create();
    $staff = User::factory()->create(['role' => UserRole::GateStaff]);
    $customer = User::factory()->create();

    $event = Event::factory()->create(['organizer_user_id' => $organizer->id]);

    // 1. Unassigned gate_staff is blocked (403)
    Sanctum::actingAs($staff);
    $this->postJson('/api/v1/gate/devices/register', [
        'event_id' => $event->id,
        'assigned_gate' => 'Gate-A',
        'device_timestamp' => CarbonImmutable::now('UTC')->toIso8601String(),
    ])->assertForbidden();

    // 2. Another organizer cannot assign staff to this event (403)
    Sanctum::actingAs($otherOrganizer);
    $this->postJson("/api/v1/organizer/events/{$event->id}/gate-staff", [
        'staff_user_id' => $staff->id,
        'assigned_gate' => 'Gate-VIP',
    ])->assertForbidden();

    // 3. Cannot assign a regular customer account as gate_staff (422)
    Sanctum::actingAs($organizer);
    $this->postJson("/api/v1/organizer/events/{$event->id}/gate-staff", [
        'staff_user_id' => $customer->id,
        'assigned_gate' => 'Gate-VIP',
    ])->assertUnprocessable()->assertJsonPath('error.code', 'INVALID_GATE_STAFF_USER');

    // 4. Event owner assigns gate_staff to Gate-VIP
    $this->postJson("/api/v1/organizer/events/{$event->id}/gate-staff", [
        'staff_user_id' => $staff->id,
        'assigned_gate' => 'Gate-VIP',
    ])->assertCreated()->assertJsonPath('data.assigned_gate', 'Gate-VIP');

    // 5. Assigned staff registers device; server enforces Gate-VIP even if client sends another gate
    Sanctum::actingAs($staff);
    $reg = $this->postJson('/api/v1/gate/devices/register', [
        'event_id' => $event->id,
        'assigned_gate' => 'Gate-Spoofed',
        'device_timestamp' => CarbonImmutable::now('UTC')->toIso8601String(),
    ])->assertCreated()->assertJsonPath('data.assigned_gate', 'Gate-VIP');

    $deviceToken = (string) $reg->json('data.device_token');

    // 6. Organizer removes staff -> active gate device is automatically revoked
    Sanctum::actingAs($organizer);
    $this->deleteJson("/api/v1/organizer/events/{$event->id}/gate-staff/{$staff->id}")
        ->assertOk()
        ->assertJsonPath('data.revoked_devices_count', 1);

    // 7. Previously issued device token is immediately blocked from downloading manifest
    Sanctum::actingAs($staff);
    $this->withHeader('X-Gate-Device-Token', $deviceToken)
        ->getJson("/api/v1/gate/events/{$event->id}/manifest")
        ->assertForbidden();
});
