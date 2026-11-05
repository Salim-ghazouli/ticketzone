<?php
// app/DTOs/Auth/LoginData.php

declare(strict_types=1);

namespace App\DTOs\Auth;

final readonly class LoginData
{
    public function __construct(
        public string $phone,
        public string $password,
        public string $deviceName,
        public ?string $ipAddress,
    ) {}
}
