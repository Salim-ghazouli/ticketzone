<?php
// app/DTOs/Auth/VerifyOtpData.php

declare(strict_types=1);

namespace App\DTOs\Auth;

final readonly class VerifyOtpData
{
    public function __construct(
        public string $phone,
        public string $code,
        public string $deviceName,
        public ?string $ipAddress,
    ) {}
}
