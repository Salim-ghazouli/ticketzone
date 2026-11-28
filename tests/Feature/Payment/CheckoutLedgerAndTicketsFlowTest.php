<?php

declare(strict_types=1);

use App\Enums\PaymentGatewayAdapter;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Jobs\Payment\PaymentReconciliationJob;
use App\Models\Event;
use App\Models\EventTicketTier;
use App\Models\Payment;
use App\Models\User;
use App\Services\Ticket\TicketQrSigner;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $keypair = sodium_crypto_sign_keypair();
    config()->set('ticketzone.signing.active_kid', 'tz-test-key-v1');
    config()->set('ticketzone.signing.private_key_base64', base64_encode(sodium_crypto_sign_secretkey($keypair)));
    config()->set('ticketzone.signing.public_key_base64', base64_encode(sodium_crypto_sign_publickey($keypair)));
});

function createHeldOrderForCustomer(User $buyer): array
{
    $event = Event::factory()->create();
    $tier = EventTicketTier::factory()->create([
        'event_id' => $event->id,
        'price' => '100000.00',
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

    Sanctum::actingAs($buyer);
    $holdRes = test()->withHeader('Idempotency-Key', 'hold-ord-' . uniqid())
        ->postJson("/api/v1/events/{$event->id}/holds", [
            'event_seat_ids' => [$eventSeatId],
        ])->assertCreated();

    return [(int) $holdRes->json('data.order_id'), $eventSeatId, $event];
}

it('completes mock checkout atomically, balances append-only ledger, signs Ed25519 QR, and enforces IDOR on tickets/orders', function (): void {
    $buyer = User::factory()->create();
    $otherUser = User::factory()->create();
    [$orderId, $eventSeatId] = createHeldOrderForCustomer($buyer);

    Sanctum::actingAs($buyer);
    $checkout = $this->withHeader('Idempotency-Key', 'pay-mock-key-001')
        ->postJson("/api/v1/orders/{$orderId}/checkout", [
            'gateway_adapter' => 'mock',
        ]);

    $checkout->assertCreated()
        ->assertJsonPath('data.order.status', 'paid')
        ->assertJsonPath('data.payment.status', 'succeeded')
        ->assertJsonCount(1, 'data.tickets');

    $ticketId = (string) $checkout->json('data.tickets.0.ticket_id');
    $qrPayload = (string) $checkout->json('data.tickets.0.qr_payload');
    $qrSignature = (string) $checkout->json('data.tickets.0.qr_signature');

    // Verify Ed25519 signature cryptographically using public key
    /** @var TicketQrSigner $signer */
    $signer = app(TicketQrSigner::class);
    expect($signer->verifySignature($qrPayload, $qrSignature, $signer->activePublicKeyBase64()))->toBeTrue();

    // Verify idempotent retry does NOT duplicate payments, ledger, or tickets
    $this->withHeader('Idempotency-Key', 'pay-mock-key-001')
        ->postJson("/api/v1/orders/{$orderId}/checkout", ['gateway_adapter' => 'mock'])
        ->assertOk()
        ->assertJsonPath('data.tickets.0.ticket_id', $ticketId);

    $this->assertDatabaseCount('tickets', 1);
    $this->assertDatabaseCount('ticket_ownership_history', 1);
    $this->assertDatabaseCount('ledger_transactions', 1);

    // Verify double-entry invariant: SUM(debit) == SUM(credit) == 100000.00
    $debits = (string) DB::table('ledger_entries')->where('direction', 'debit')->sum('amount');
    $credits = (string) DB::table('ledger_entries')->where('direction', 'credit')->sum('amount');
    expect(bccomp($debits, $credits, 2))->toBe(0)
        ->and(bccomp($debits, '100000.00', 2))->toBe(0);

    // Verify Append-Only trigger forbids ledger mutation
    expect(static fn () => DB::table('ledger_entries')->delete())->toThrow(QueryException::class);

    // Seat must be sold with cleared hold columns
    $seat = DB::table('event_seats')->select(['status', 'held_by_user_id', 'hold_token'])->where('id', $eventSeatId)->first();
    expect($seat->status)->toBe('sold')
        ->and($seat->held_by_user_id)->toBeNull()
        ->and($seat->hold_token)->toBeNull();

    // UC-C21 & UC-C22: Owner can view ticket and orders; another user gets 403
    $this->getJson("/api/v1/tickets/{$ticketId}")->assertOk()->assertJsonPath('data.qr.payload', $qrPayload);
    $this->getJson('/api/v1/orders')->assertOk()->assertJsonCount(1, 'data');

    Sanctum::actingAs($otherUser);
    $this->getJson("/api/v1/tickets/{$ticketId}")->assertForbidden();
    $this->getJson("/api/v1/orders/{$orderId}")->assertForbidden();
});

it('supports voucher issuance and payment_agent confirmation with audit logging', function (): void {
    $buyer = User::factory()->create();
    $agent = User::factory()->create(['role' => UserRole::PaymentAgent]);
    [$orderId] = createHeldOrderForCustomer($buyer);

    Sanctum::actingAs($buyer);
    $voucherRes = $this->withHeader('Idempotency-Key', 'pay-voucher-001')
        ->postJson("/api/v1/orders/{$orderId}/checkout", [
            'gateway_adapter' => 'voucher',
        ]);

    $voucherRes->assertCreated()
        ->assertJsonPath('data.order.status', 'awaiting_voucher')
        ->assertJsonPath('data.payment.status', 'initiated');

    $voucherCode = (string) $voucherRes->json('data.voucher.voucher_code');

    // Regular customer cannot confirm voucher
    $this->withHeader('Idempotency-Key', 'confirm-v-001')
        ->postJson("/api/v1/agent/vouchers/{$voucherCode}/confirm")
        ->assertForbidden();

    // Authorized payment_agent confirms cash receipt -> order paid + ticket issued
    Sanctum::actingAs($agent);
    $this->withHeader('Idempotency-Key', 'confirm-v-001')
        ->postJson("/api/v1/agent/vouchers/{$voucherCode}/confirm")
        ->assertOk()
        ->assertJsonPath('data.order.status', 'paid')
        ->assertJsonCount(1, 'data.tickets');

    $this->assertDatabaseHas('audit_logs', [
        'actor_user_id' => $agent->id,
        'action' => 'voucher_confirmed',
    ]);
});

it('auto-refunds late succeeded payments when seat hold expired via PaymentReconciliationJob', function (): void {
    $buyer = User::factory()->create();
    [$orderId, $eventSeatId] = createHeldOrderForCustomer($buyer);

    // Simulate hold expiring before a late webhook/succeeded payment is reconciled
    $past = CarbonImmutable::now('UTC')->subMinutes(5);
    DB::table('event_seats')->where('id', $eventSeatId)->update(['hold_expires_at' => $past]);
    DB::table('orders')->where('id', $orderId)->update(['expires_at' => $past]);

    $payment = Payment::query()->create([
        'order_id' => $orderId,
        'gateway_adapter' => PaymentGatewayAdapter::Sandbox,
        'currency' => 'SYP',
        'amount' => '100000.00',
        'status' => PaymentStatus::Succeeded,
        'idempotency_key' => 'late-webhook-001',
        'provider_ref' => 'PROV-LATE-001',
        'confirmed_at' => CarbonImmutable::now('UTC'),
        'reconciled_at' => null,
    ]);

    app()->call([new PaymentReconciliationJob(), 'handle']);

    $this->assertDatabaseHas('refunds', [
        'payment_id' => $payment->id,
        'reason' => 'hold_expired',
        'status' => 'succeeded',
    ]);
    $this->assertDatabaseHas('payments', [
        'id' => $payment->id,
        'status' => 'refunded',
    ]);
    $this->assertDatabaseCount('tickets', 0);
});
