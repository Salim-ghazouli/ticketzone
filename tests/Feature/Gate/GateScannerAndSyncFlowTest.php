<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Event;
use App\Models\EventGateStaff;
use App\Models\EventTicketTier;
use App\Models\User;
use App\Services\Ticket\TicketQrSigner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    Storage::fake('local');
    $kp = sodium_crypto_sign_keypair();
    config()->set('ticketzone.signing.active_kid', 'tz-gate-key-v1');
    config()->set('ticketzone.signing.private_key_base64', base64_encode(sodium_crypto_sign_secretkey($kp)));
    config()->set('ticketzone.signing.public_key_base64', base64_encode(sodium_crypto_sign_publickey($kp)));
});

function seedIssuedTicketForGateTests(): array
{
    $buyer = User::factory()->create();
    $event = Event::factory()->create();
    $tier = EventTicketTier::factory()->create([
        'event_id' => $event->id,
        'price' => '50000.00',
        'currency' => 'SYP',
        'assigned_gate' => 'Gate-A',
    ]);
    $seatId = DB::table('seats')->insertGetId([
        'venue_layout_id' => $event->venue_layout_id,
        'section_code' => 'A',
        'row_label' => 'R1',
        'seat_index_in_row' => 1,
        'seat_number' => 'A1',
        'x_coord' => 10,
        'y_coord' => 10,
    ]);
    $eventSeatId = DB::table('event_seats')->insertGetId([
        'event_id' => $event->id,
        'seat_id' => $seatId,
        'tier_id' => $tier->id,
        'row_label' => 'R1',
        'seat_index_in_row' => 1,
        'price' => '50000.00',
        'status' => 'available',
        'version' => 1,
        'created_at' => CarbonImmutable::now('UTC'),
        'updated_at' => CarbonImmutable::now('UTC'),
    ]);

    Sanctum::actingAs($buyer);
    $hold = test()->withHeader('Idempotency-Key', 'gate-hold-' . uniqid())
        ->postJson("/api/v1/events/{$event->id}/holds", ['event_seat_ids' => [$eventSeatId]])
        ->assertCreated();

    $orderId = (int) $hold->json('data.order_id');
    $checkout = test()->withHeader('Idempotency-Key', 'gate-pay-' . uniqid())
        ->postJson("/api/v1/orders/{$orderId}/checkout", ['gateway_adapter' => 'mock'])
        ->assertCreated();

    return [$event, (string) $checkout->json('data.tickets.0.ticket_id')];
}

it('registers gate device, downloads Ed25519-signed manifest, syncs scans idempotently, and detects cross-gate duplicate conflicts', function (): void {
    [$event, $ticketId] = seedIssuedTicketForGateTests();
    $staffA = User::factory()->create(['role' => UserRole::GateStaff]);
    $staffB = User::factory()->create(['role' => UserRole::GateStaff]);

    EventGateStaff::query()->create([
        'event_id' => $event->id,
        'staff_user_id' => $staffA->id,
        'assigned_by_user_id' => $event->organizer_user_id,
        'assigned_gate' => 'Gate-A',
    ]);
    EventGateStaff::query()->create([
        'event_id' => $event->id,
        'staff_user_id' => $staffB->id,
        'assigned_by_user_id' => $event->organizer_user_id,
        'assigned_gate' => 'Gate-B',
    ]);

    // 1. UC-G01: Rejects excessive clock drift (> 5 min)
    Sanctum::actingAs($staffA);
    $this->postJson('/api/v1/gate/devices/register', [
        'event_id' => $event->id,
        'assigned_gate' => 'Gate-A',
        'device_timestamp' => CarbonImmutable::now('UTC')->subMinutes(10)->toIso8601String(),
    ])->assertStatus(422)->assertJsonPath('error.code', 'CLOCK_DRIFT_EXCEEDED');

    // Register Device A & Device B
    $regA = $this->postJson('/api/v1/gate/devices/register', [
        'event_id' => $event->id,
        'assigned_gate' => 'Gate-A',
        'device_timestamp' => CarbonImmutable::now('UTC')->toIso8601String(),
    ])->assertCreated();
    $tokenA = (string) $regA->json('data.device_token');
    $deviceAId = (int) $regA->json('data.device_id');

    Sanctum::actingAs($staffB);
    $regB = $this->postJson('/api/v1/gate/devices/register', [
        'event_id' => $event->id,
        'assigned_gate' => 'Gate-B',
        'device_timestamp' => CarbonImmutable::now('UTC')->toIso8601String(),
    ])->assertCreated();
    $tokenB = (string) $regB->json('data.device_token');

    // 2. UC-G02: Device A downloads signed manifest and verifies signature
    Sanctum::actingAs($staffA);
    $manifestRes = $this->withHeader('X-Gate-Device-Token', $tokenA)
        ->getJson("/api/v1/gate/events/{$event->id}/manifest")
        ->assertOk()
        ->assertJsonPath('data.manifest_version', 1)
        ->assertJsonCount(1, 'data.payload.tickets');

    /** @var TicketQrSigner $signer */
    $signer = app(TicketQrSigner::class);
    $payloadHash = (string) $manifestRes->json('data.payload_hash');
    $serverSig = (string) $manifestRes->json('data.server_signature');
    expect($signer->verifySignature($payloadHash, $serverSig, $signer->activePublicKeyBase64()))->toBeTrue();

    // 3. UC-G05: Device A syncs first scan -> ticket becomes used
    $scanUuidA = (string) Str::uuid();
    $this->withHeader('X-Gate-Device-Token', $tokenA)
        ->postJson('/api/v1/gate/scans/sync', [
            'event_id' => $event->id,
            'scans' => [[
                'scan_uuid' => $scanUuidA,
                'ticket_id' => $ticketId,
                'scanned_version' => 1,
                'local_result' => 'accepted',
                'scanned_at' => CarbonImmutable::now('UTC')->subSeconds(30)->toIso8601String(),
            ]],
        ])
        ->assertOk()
        ->assertJsonPath('data.processed_count', 1)
        ->assertJsonPath('data.duplicate_conflicts_count', 0);

    $this->assertDatabaseHas('tickets', ['id' => $ticketId, 'status' => 'used']);

    // Idempotent retry of same scan_uuid from Device A
    $this->withHeader('X-Gate-Device-Token', $tokenA)
        ->postJson('/api/v1/gate/scans/sync', [
            'event_id' => $event->id,
            'scans' => [[
                'scan_uuid' => $scanUuidA,
                'ticket_id' => $ticketId,
                'scanned_version' => 1,
                'local_result' => 'accepted',
                'scanned_at' => CarbonImmutable::now('UTC')->subSeconds(30)->toIso8601String(),
            ]],
        ])
        ->assertOk()
        ->assertJsonPath('data.processed_count', 0)
        ->assertJsonPath('data.already_synced_count', 1);

    // 4. Cross-gate duplicate conflict: Device B syncs cloned ticket -> flagged as conflict + audit logged
    Sanctum::actingAs($staffB);
    $scanUuidB = (string) Str::uuid();
    $this->withHeader('X-Gate-Device-Token', $tokenB)
        ->postJson('/api/v1/gate/scans/sync', [
            'event_id' => $event->id,
            'scans' => [[
                'scan_uuid' => $scanUuidB,
                'ticket_id' => $ticketId,
                'scanned_version' => 1,
                'local_result' => 'accepted',
                'scanned_at' => CarbonImmutable::now('UTC')->subSeconds(10)->toIso8601String(),
            ]],
        ])
        ->assertOk()
        ->assertJsonPath('data.processed_count', 1)
        ->assertJsonPath('data.duplicate_conflicts_count', 1)
        ->assertJsonPath('data.conflict_scan_uuids.0', $scanUuidB);

    $this->assertDatabaseHas('gate_scans', [
        'scan_uuid' => $scanUuidB,
        'is_duplicate_conflict' => 1,
    ]);
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'duplicate_gate_scan_detected',
        'entity_id' => $ticketId,
    ]);

    // 5. Revoking Device A immediately blocks future manifest/sync calls
    Sanctum::actingAs($staffA);
    $this->postJson("/api/v1/gate/devices/{$deviceAId}/revoke")->assertOk();
    $this->withHeader('X-Gate-Device-Token', $tokenA)
        ->getJson("/api/v1/gate/events/{$event->id}/manifest")
        ->assertForbidden();
});
