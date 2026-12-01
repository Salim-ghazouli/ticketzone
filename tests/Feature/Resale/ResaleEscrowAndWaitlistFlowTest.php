<?php

declare(strict_types=1);

use App\Jobs\Notifications\ProcessNotificationOutboxJob;
use App\Jobs\Waitlist\ExpireWaitlistOffersJob;
use App\Models\Event;
use App\Models\EventTicketTier;
use App\Models\User;
use App\Services\Gate\OfflineTicketVerifier;
use App\Services\Ticket\TicketQrSigner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $kp = sodium_crypto_sign_keypair();
    config()->set('ticketzone.signing.active_kid', 'tz-resale-key-v1');
    config()->set('ticketzone.signing.private_key_base64', base64_encode(sodium_crypto_sign_secretkey($kp)));
    config()->set('ticketzone.signing.public_key_base64', base64_encode(sodium_crypto_sign_publickey($kp)));
});

function seedSoldOutEventWithOneTicket(User $seller): array
{
    $event = Event::factory()->create([
        'resale_allowed' => true,
        'max_resale_markup_ratio' => '1.20',
        'resale_cutoff_minutes' => 60,
    ]);
    $tier = EventTicketTier::factory()->create([
        'event_id' => $event->id,
        'price' => '100000.00',
        'max_resale_price' => '120000.00',
        'currency' => 'SYP',
        'assigned_gate' => 'Gate-VIP',
    ]);
    $seatId = DB::table('seats')->insertGetId([
        'venue_layout_id' => $event->venue_layout_id,
        'section_code' => 'VIP',
        'row_label' => 'A',
        'seat_index_in_row' => 1,
        'seat_number' => 'A1',
        'x_coord' => 10,
        'y_coord' => 10,
    ]);
    $eventSeatId = DB::table('event_seats')->insertGetId([
        'event_id' => $event->id,
        'seat_id' => $seatId,
        'tier_id' => $tier->id,
        'row_label' => 'A',
        'seat_index_in_row' => 1,
        'price' => '100000.00',
        'status' => 'available',
        'version' => 1,
        'created_at' => CarbonImmutable::now('UTC'),
        'updated_at' => CarbonImmutable::now('UTC'),
    ]);

    Sanctum::actingAs($seller);
    $hold = test()->withHeader('Idempotency-Key', 'resale-seed-hold-' . uniqid())
        ->postJson("/api/v1/events/{$event->id}/holds", ['event_seat_ids' => [$eventSeatId]])
        ->assertCreated();

    $orderId = (int) $hold->json('data.order_id');
    $checkout = test()->withHeader('Idempotency-Key', 'resale-seed-pay-' . uniqid())
        ->postJson("/api/v1/orders/{$orderId}/checkout", ['gateway_adapter' => 'mock'])
        ->assertCreated();

    return [
        $event,
        $tier,
        (string) $checkout->json('data.tickets.0.ticket_id'),
        (string) $checkout->json('data.tickets.0.qr_payload'),
        (string) $checkout->json('data.tickets.0.qr_signature'),
    ];
}

it('enforces price cap, runs FIFO waitlist with 15m rotation and outbox, settles escrow ledger, and invalidates old QR', function (): void {
    $seller = User::factory()->create();
    $waiter1 = User::factory()->create();
    $waiter2 = User::factory()->create();
    $outsider = User::factory()->create();

    [$event, $tier, $ticketId, $oldQrPayload, $oldQrSig] = seedSoldOutEventWithOneTicket($seller);

    // 1. UC-C20: Waiter 1 and Waiter 2 join waitlist (tier has 0 available seats)
    Sanctum::actingAs($waiter1);
    $w1Res = $this->postJson("/api/v1/events/{$event->id}/waitlist", ['tier_id' => $tier->id])->assertCreated();
    $w1Id = (int) $w1Res->json('data.waitlist_entry_id');

    // Duplicate waitlist join blocked
    $this->postJson("/api/v1/events/{$event->id}/waitlist", ['tier_id' => $tier->id])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'WAITLIST_ALREADY_JOINED');

    Sanctum::actingAs($waiter2);
    $this->postJson("/api/v1/events/{$event->id}/waitlist", ['tier_id' => $tier->id])->assertCreated();

    // 2. UC-C23: Seller tries price above 120000.00 cap -> rejected with 422
    Sanctum::actingAs($seller);
    $this->postJson('/api/v1/resale/listings', [
        'ticket_id' => $ticketId,
        'asking_price' => '150000.00',
    ])->assertStatus(422)->assertJsonPath('error.code', 'RESALE_PRICE_CAP_EXCEEDED');

    // Seller lists within cap (110000.00) -> auto-reserved for Waiter 1 + Outbox notification enqueued
    $listRes = $this->postJson('/api/v1/resale/listings', [
        'ticket_id' => $ticketId,
        'asking_price' => '110000.00',
    ])->assertCreated()
        ->assertJsonPath('data.status', 'reserved_waitlist');

    $listingId = (int) $listRes->json('data.listing_id');
    $this->assertDatabaseHas('waitlist_entries', ['id' => $w1Id, 'status' => 'offered', 'offered_listing_id' => $listingId]);
    $this->assertDatabaseHas('notification_logs', ['user_id' => $waiter1->id, 'waitlist_entry_id' => $w1Id]);

    // Process outbox job -> marks notification sent
    app()->call([new ProcessNotificationOutboxJob(), 'handle']);
    $this->assertDatabaseHas('notification_logs', ['user_id' => $waiter1->id, 'status' => 'sent']);

    // Outsider cannot hijack listing during Waiter 1's 15-minute window
    Sanctum::actingAs($outsider);
    $this->withHeader('Idempotency-Key', 'hijack-attempt-001')
        ->postJson("/api/v1/resale/listings/{$listingId}/purchase")
        ->assertStatus(409);

    // 3. Simulate 15-minute expiry -> ExpireWaitlistOffersJob rotates offer to Waiter 2
    $past = CarbonImmutable::now('UTC')->subMinute();
    DB::table('waitlist_entries')->where('id', $w1Id)->update(['offer_expires_at' => $past]);
    DB::table('resale_listings')->where('id', $listingId)->update(['lock_expires_at' => $past]);

    app()->call([new ExpireWaitlistOffersJob(), 'handle']);

    $this->assertDatabaseHas('waitlist_entries', ['id' => $w1Id, 'status' => 'expired']);
    $this->assertDatabaseHas('waitlist_entries', ['user_id' => $waiter2->id, 'status' => 'offered', 'offered_listing_id' => $listingId]);

    // 4. UC-C24: Waiter 2 purchases via Escrow -> ownership transferred, version=2, old QR invalidated
    Sanctum::actingAs($waiter2);
    $buyRes = $this->withHeader('Idempotency-Key', 'escrow-buy-w2-001')
        ->postJson("/api/v1/resale/listings/{$listingId}/purchase")
        ->assertCreated()
        ->assertJsonPath('data.order.order_type', 'resale')
        ->assertJsonPath('data.order.status', 'paid')
        ->assertJsonPath('data.order.platform_fee', '5500.00')
        ->assertJsonPath('data.ticket.owner_user_id', $waiter2->id)
        ->assertJsonPath('data.ticket.version', 2);

    $newQrPayload = (string) $buyRes->json('data.ticket.qr_payload');
    $newQrSig = (string) $buyRes->json('data.ticket.qr_signature');

    // Ownership history must have 2 immutable rows (v1 initial + v2 transfer)
    $this->assertDatabaseHas('ticket_ownership_history', [
        'ticket_id' => $ticketId,
        'from_user_id' => $seller->id,
        'to_user_id' => $waiter2->id,
        'new_version' => 2,
    ]);

    // Escrow ledger invariant: total debits == total credits across all transactions
    $debits = (string) DB::table('ledger_entries')->where('direction', 'debit')->sum('amount');
    $credits = (string) DB::table('ledger_entries')->where('direction', 'credit')->sum('amount');
    expect(bccomp($debits, $credits, 2))->toBe(0);

    // 5. Mandatory Security Check: Offline Gate Verifier MUST reject old v1 QR and accept new v2 QR
    /** @var TicketQrSigner $signer */
    $signer = app(TicketQrSigner::class);
    /** @var OfflineTicketVerifier $verifier */
    $verifier = app(OfflineTicketVerifier::class);

    $updatedManifest = [
        'event_id' => $event->id,
        'signing_keys' => [['kid' => $signer->activeKid(), 'public_key' => $signer->activePublicKeyBase64(), 'status' => 'active']],
        'tickets' => [[
            'ticket_id' => $ticketId,
            'version' => 2,
            'status' => 'valid',
            'assigned_gate' => 'Gate-VIP',
            'kid' => $signer->activeKid(),
        ]],
    ];

    $oldCheck = $verifier->verify($oldQrPayload, $oldQrSig, $updatedManifest);
    $newCheck = $verifier->verify($newQrPayload, $newQrSig, $updatedManifest);

    expect($oldCheck->accepted)->toBeFalse()
        ->and($oldCheck->reasonCode)->toBe('STALE_TICKET_VERSION')
        ->and($newCheck->accepted)->toBeTrue();
});
