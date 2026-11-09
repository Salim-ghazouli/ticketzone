<?php
// app/Services/Notifications/LogRedactedMockSmsSender.php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Services\Notifications\Contracts\SmsSenderInterface;
use Psr\Log\LoggerInterface;

final readonly class LogRedactedMockSmsSender implements SmsSenderInterface
{
    public function __construct(
        private LoggerInterface $logger,
    ) {}

    public function sendOtp(string $phone, #[\SensitiveParameter] string $plainOtpCode): void
    {
        // RedactSensitiveDataTap automatically masks 'phone' and scrubs 'otp' in logs
        $this->logger->info('Dispatched OTP SMS via mock gateway.', [
            'phone' => $phone,
            'otp' => $plainOtpCode,
        ]);
        if (app()->environment('local', 'testing')) {
            file_put_contents(
                storage_path('logs/latest_otp.txt'),
                "[" . now()->toDateTimeString() . "] Phone: $phone | OTP: $plainOtpCode" . PHP_EOL,
                FILE_APPEND
            );
        }
    }
}
