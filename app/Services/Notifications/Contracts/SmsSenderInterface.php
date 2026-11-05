<?php
// app/Services/Notifications/Contracts/SmsSenderInterface.php

declare(strict_types=1);

namespace App\Services\Notifications\Contracts;

interface SmsSenderInterface
{
    public function sendOtp(string $phone, #[\SensitiveParameter] string $plainOtpCode): void;
}
