<?php
// app/Services/Auth/OtpHasher.php

declare(strict_types=1);

namespace App\Services\Auth;

use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class OtpHasher
{
    public function __construct(
        private ConfigRepository $config,
    ) {}

    public function generateNumericCode(): string
    {
        $length = (int) $this->config->get('ticketzone.otp.length', 6);
        $max = (10 ** $length) - 1;

        return str_pad((string) random_int(0, $max), $length, '0', STR_PAD_LEFT);
    }

    public function hash(string $plainCode): string
    {
        $appKey = (string) $this->config->get('app.key');

        return hash_hmac('sha256', $plainCode, $appKey);
    }

    public function matches(string $knownHash, string $plainCandidate): bool
    {
        return hash_equals($knownHash, $this->hash($plainCandidate));
    }
}
