<?php

declare(strict_types=1);

use App\Services\Auth\OtpHasher;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Mockery\MockInterface;

it('generates 6-digit numeric OTP codes and verifies HMAC hashes in constant time', function (): void {
    // 1. Mock the ConfigRepository to avoid booting the full framework for a simple unit test
    /** @var ConfigRepository&MockInterface $configMock */
    $configMock = Mockery::mock(ConfigRepository::class);

    // 2. Define the expected behavior of the config mock
    $configMock->shouldReceive('get')
        ->with('ticketzone.otp.length', 6)
        ->andReturn(6);

    $configMock->shouldReceive('get')
        ->with('app.key')
        ->andReturn('base64:mocked-app-key-for-testing-purposes-only=');

    // 3. Instantiate the OtpHasher with the mock
    $hasher = new OtpHasher($configMock);

    // 4. Perform the logic
    $plain = $hasher->generateNumericCode();
    $digest = $hasher->hash($plain);

    // 5. Assertions
    expect($plain)->toHaveLength(6)
        ->and(ctype_digit($plain))->toBeTrue()
        ->and($digest)->toHaveLength(64)
        ->and($hasher->matches($digest, $plain))->toBeTrue()
        ->and($hasher->matches($digest, '000000' === $plain ? '999999' : '000000'))->toBeFalse();
});
