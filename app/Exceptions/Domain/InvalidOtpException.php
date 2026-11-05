<?php
// app/Exceptions/Domain/InvalidOtpException.php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use Symfony\Component\HttpFoundation\Response;

final class InvalidOtpException extends DomainException
{
    public static function invalidOrExpired(): self
    {
        return new self('The verification code is invalid or has expired.');
    }

    public static function maxAttemptsExceeded(): self
    {
        return new self('Maximum OTP verification attempts exceeded. Please request a new code.');
    }

    public function httpStatus(): int
    {
        return Response::HTTP_UNPROCESSABLE_ENTITY; // 422
    }

    public function errorCode(): string
    {
        return 'OTP_VERIFICATION_FAILED';
    }
}
