<?php
// app/Exceptions/Domain/PhoneNotVerifiedException.php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use Symfony\Component\HttpFoundation\Response;

final class PhoneNotVerifiedException extends DomainException
{
    public static function create(): self
    {
        return new self('Phone number must be verified before signing in.');
    }

    public function httpStatus(): int
    {
        return Response::HTTP_FORBIDDEN; // 403
    }

    public function errorCode(): string
    {
        return 'PHONE_NOT_VERIFIED';
    }
}