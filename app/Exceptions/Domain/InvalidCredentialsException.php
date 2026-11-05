<?php
// app/Exceptions/Domain/InvalidCredentialsException.php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use Symfony\Component\HttpFoundation\Response;

final class InvalidCredentialsException extends DomainException
{
    public static function create(): self
    {
        return new self('Invalid phone number or password.');
    }

    public function httpStatus(): int
    {
        return Response::HTTP_UNAUTHORIZED; // 401
    }

    public function errorCode(): string
    {
        return 'INVALID_CREDENTIALS';
    }
}
