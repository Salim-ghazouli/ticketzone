<?php
// app/Exceptions/Domain/AccountSuspendedException.php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use Symfony\Component\HttpFoundation\Response;

final class AccountSuspendedException extends DomainException
{
    public static function create(): self
    {
        return new self('This account has been suspended.');
    }

    public function httpStatus(): int
    {
        return Response::HTTP_FORBIDDEN; // 403
    }

    public function errorCode(): string
    {
        return 'ACCOUNT_SUSPENDED';
    }
}
