<?php
// app/DTOs/Auth/ResendOtpData.php

declare(strict_types=1);

namespace App\DTOs\Auth;

final readonly class ResendOtpData
{
    public function __construct(
        public string $phone,
        public ?string $ipAddress,
    ) {}
}
