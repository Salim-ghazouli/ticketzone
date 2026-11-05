<?php
// app/DTOs/Auth/RegisterCustomerData.php

declare(strict_types=1);

namespace App\DTOs\Auth;

final readonly class RegisterCustomerData
{
    public function __construct(
        public string $name,
        public string $phone,
        public string $password,
        public ?string $ipAddress,
    ) {}
}
