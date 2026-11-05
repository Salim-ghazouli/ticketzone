<?php
// app/Exceptions/Domain/InvalidStateTransitionException.php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use Symfony\Component\HttpFoundation\Response;

final class InvalidStateTransitionException extends DomainException
{
    public static function make(string $entity, string $from, string $to): self
    {
        return new self(
            message: sprintf('Transition from [%s] to [%s] is not permitted for %s.', $from, $to, $entity),
            details: ['entity' => $entity, 'from' => $from, 'to' => $to],
        );
    }

    public function httpStatus(): int
    {
        return Response::HTTP_CONFLICT; // 409
    }

    public function errorCode(): string
    {
        return 'INVALID_STATE_TRANSITION';
    }
}
