<?php
// app/Exceptions/Domain/PhoneAlreadyRegisteredException.php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use Symfony\Component\HttpFoundation\Response;

final class PhoneAlreadyRegisteredException extends DomainException
{
    public static function create(): self
    {
        return new self('An account with this phone number already exists.');
    }

    public function httpStatus(): int
    {
        return Response::HTTP_CONFLICT; // 409
    }

    public function errorCode(): string
    {
        return 'PHONE_ALREADY_REGISTERED';
    }
}
