<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\EventTicketTier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $keypair = sodium_crypto_sign_keypair();
    config()->set('ticketzone.signing.active_kid', 'tz-test-key-v1');
    config()->set('ticketzone.signing.private_key_base64', base64_encode(sodium_crypto_sign_secretkey($keypair)));
    config()->set('ticketzone.signing.public_key_base64', base64_encode(sodium_crypto_sign_publickey($keypair)));

    config()->set('ticketzone.stripe.secret_key', 'sk_test_fake_key');
    config()->set('ticketzone.stripe.webhook_secret', 'whsec_test_secret');
});

function buildStripeSignatureHeader(string $payload, string $secret): string
{
    $ts = time();
    $sig = hash_hmac('sha256', "{$ts}.{$payload}", $secret);

    return "t={$ts},v1={$sig}";
}

function holdSeatForStripeTest(User $buyer): array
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
    $res = test()->withHeader('Idempotency-Key', 'hold-stripe-' . uniqid())
        ->postJson("/api/v1/events/{$event->id}/holds", ['event_seat_ids' => [$eventSeatId]])
        ->assertCreated();

    return [(int) $res->json('data.order_id'), $eventSeatId];
}

it('creates a Stripe PaymentIntent and settles order + Ed25519 ticket on valid webhook', function (): void {
    Http::fake([
        'https://api.stripe.com/v1/payment_intents' => Http::response([
            'id' => 'pi_test_123456',
            'client_secret' => 'pi_test_123456_secret_abc',
        ], 200),
    ]);

    $buyer = User::factory()->create();
    [$orderId] = holdSeatForStripeTest($buyer);

    Sanctum::actingAs($buyer);
    $this->withHeader('Idempotency-Key', 'stripe-pay-001')
        ->postJson("/api/v1/orders/{$orderId}/checkout", ['gateway_adapter' => 'sandbox'])
        ->assertCreated()
        ->assertJsonPath('data.order.status', 'pending')
        ->assertJsonPath('data.payment.status', 'initiated')
        ->assertJsonPath('data.payment.provider_ref', 'pi_test_123456')
        ->assertJsonPath('data.payment.client_secret', 'pi_test_123456_secret_abc');

    $webhookPayload = json_encode([
        'type' => 'payment_intent.succeeded',
        'data' => ['object' => ['id' => 'pi_test_123456']],
    ], JSON_THROW_ON_ERROR);

    // Invalid signature must be rejected
    $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => 't=' . time() . ',v1=invalid_sig',
    ], $webhookPayload)->assertUnprocessable();

    // Valid signature settles order, ledger, and issues signed ticket
    $validSig = buildStripeSignatureHeader($webhookPayload, 'whsec_test_secret');
    $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => $validSig,
    ], $webhookPayload)
        ->assertOk()
        ->assertJsonPath('data.outcome', 'settled');

    $this->assertDatabaseHas('orders', ['id' => $orderId, 'status' => 'paid']);
    $this->assertDatabaseCount('tickets', 1);
    $this->assertDatabaseCount('ledger_transactions', 1);
});

it('auto-refunds when Stripe succeeded webhook arrives after hold expiration', function (): void {
    Http::fake([
        'https://api.stripe.com/v1/payment_intents' => Http::response([
            'id' => 'pi_test_expired_999',
            'client_secret' => 'pi_test_expired_999_secret_xyz',
        ], 200),
    ]);

    $buyer = User::factory()->create();
    [$orderId, $eventSeatId] = holdSeatForStripeTest($buyer);

    Sanctum::actingAs($buyer);
    $this->withHeader('Idempotency-Key', 'stripe-pay-exp-001')
        ->postJson("/api/v1/orders/{$orderId}/checkout", ['gateway_adapter' => 'sandbox'])
        ->assertCreated();

    // Expire hold before webhook arrives
    $past = CarbonImmutable::now('UTC')->subMinutes(5);
    DB::table('event_seats')->where('id', $eventSeatId)->update(['hold_expires_at' => $past]);
    DB::table('orders')->where('id', $orderId)->update(['expires_at' => $past]);

    $payload = json_encode([
        'type' => 'payment_intent.succeeded',
        'data' => ['object' => ['id' => 'pi_test_expired_999']],
    ], JSON_THROW_ON_ERROR);

    $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => buildStripeSignatureHeader($payload, 'whsec_test_secret'),
    ], $payload)
        ->assertOk()
        ->assertJsonPath('data.outcome', 'auto_refunded');

    $this->assertDatabaseHas('refunds', ['reason' => 'hold_expired', 'status' => 'succeeded']);
    $this->assertDatabaseCount('tickets', 0);
});
