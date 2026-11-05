<?php
// tests/Feature/Auth/AuthenticationFlowTest.php

declare(strict_types=1);

use App\Events\Auth\OtpGenerated;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\Auth\OtpHasher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;

it('registers an unverified customer, hashes OTP, writes audit log, and dispatches OtpGenerated', function (): void {
    Event::fake([OtpGenerated::class]);

    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Mohammed Alghazouli',
        'phone' => '+963944112233',
        'password' => 'SecurePass123',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.verification_required', true)
        ->assertJsonPath('data.user.phone', '+963944112233')
        ->assertJsonPath('data.user.phone_verified', false);

    $this->assertDatabaseHas('users', [
        'phone' => '+963944112233',
        'phone_verified_at' => null,
        'role' => 'customer',
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'customer_registered',
        'entity_type' => 'users',
    ]);

    Event::assertDispatched(OtpGenerated::class, function (OtpGenerated $event): bool {
        $otp = OtpCode::query()->select(['code_hash'])->where('phone', '+963944112233')->firstOrFail();

        return $otp->code_hash !== $event->plainOtpCode
            && app(OtpHasher::class)->matches($otp->code_hash, $event->plainOtpCode);
    });
});

it('persists OTP attempt increments across failed tries and locks after 5 attempts without SQL CHECK crash', function (): void {
    $user = User::factory()->unverified()->create(['phone' => '+963955001122']);
    $hasher = app(OtpHasher::class);

    OtpCode::query()->create([
        'user_id' => $user->id,
        'phone' => $user->phone,
        'code_hash' => $hasher->hash('654321'),
        'attempts' => 0,
        'expires_at' => CarbonImmutable::now('UTC')->addMinutes(5),
        'created_at' => CarbonImmutable::now('UTC'),
    ]);

    // Bypass HTTP throttle in test to verify the 5-attempt DB lockout boundary directly
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

    for ($i = 1; $i <= 5; $i++) {
        $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => $user->phone,
            'code' => '111111',
            'device_name' => 'Android Pixel',
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'OTP_VERIFICATION_FAILED');
    }

    $otpAfterFive = OtpCode::query()->select(['attempts'])->where('phone', $user->phone)->firstOrFail();
    expect($otpAfterFive->attempts)->toBe(5);

    // 6th try with the CORRECT code must still be rejected because max attempts (5) were reached
    $this->postJson('/api/v1/auth/otp/verify', [
        'phone' => $user->phone,
        'code' => '654321',
        'device_name' => 'Android Pixel',
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'OTP_VERIFICATION_FAILED');
});

it('verifies valid OTP once, blocks OTP replay, and allows login/logout lifecycle', function (): void {
    $user = User::factory()->unverified()->create([
        'phone' => '+963966778899',
        'password_hash' => bcrypt('StrongPass99'),
    ]);

    // Login before phone verification must fail with 403
    $this->postJson('/api/v1/auth/login', [
        'phone' => $user->phone,
        'password' => 'StrongPass99',
        'device_name' => 'Windows Chrome',
    ])->assertForbidden()
        ->assertJsonPath('error.code', 'PHONE_NOT_VERIFIED');

    OtpCode::query()->create([
        'user_id' => $user->id,
        'phone' => $user->phone,
        'code_hash' => app(OtpHasher::class)->hash('482910'),
        'attempts' => 0,
        'expires_at' => CarbonImmutable::now('UTC')->addMinutes(5),
        'created_at' => CarbonImmutable::now('UTC'),
    ]);

    $verifyResponse = $this->postJson('/api/v1/auth/otp/verify', [
        'phone' => $user->phone,
        'code' => '482910',
        'device_name' => 'Windows Chrome',
    ]);

    $verifyResponse->assertOk()
        ->assertJsonPath('data.user.phone_verified', true)
        ->assertJsonStructure(['data' => ['access_token', 'expires_at', 'user']]);

    $token = (string) $verifyResponse->json('data.access_token');

    // Replaying the same OTP must be rejected
    $this->postJson('/api/v1/auth/otp/verify', [
        'phone' => $user->phone,
        'code' => '482910',
        'device_name' => 'Windows Chrome',
    ])->assertStatus(422);

    // Authenticated logout revokes token
    $this->withHeader('Authorization', 'Bearer ' . $token)
        ->postJson('/api/v1/auth/logout')
        ->assertOk();

    $this->assertDatabaseCount('personal_access_tokens', 0);
});
