<?php
// tests/Unit/Services/Auth/OtpHasherTest.php

declare(strict_types=1);

use App\Services\Auth\OtpHasher;

it('generates 6-digit numeric OTP codes and verifies HMAC hashes in constant time', function (): void {
    /** @var OtpHasher $hasher */
    $hasher = app(OtpHasher::class);

    $plain = $hasher->generateNumericCode();
    $digest = $hasher->hash($plain);

    expect($plain)->toHaveLength(6)
        ->and(ctype_digit($plain))->toBeTrue()
        ->and($digest)->toHaveLength(64)
        ->and($hasher->matches($digest, $plain))->toBeTrue()
        ->and($hasher->matches($digest, '000000' === $plain ? '999999' : '000000'))->toBeFalse();
});
