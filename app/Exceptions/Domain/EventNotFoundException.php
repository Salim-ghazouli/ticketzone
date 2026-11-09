<?php
// app/Exceptions/Domain/EventNotFoundException.php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use Symfony\Component\HttpFoundation\Response;

final class EventNotFoundException extends DomainException
{
    public static function forId(int $eventId): self
    {
        return new self(
            message: 'The requested event could not be found or is unavailable.',
            details: ['event_id' => $eventId],
        );
    }

    public function httpStatus(): int
    {
        return Response::HTTP_NOT_FOUND; // 404
    }

    public function errorCode(): string
    {
        return 'EVENT_NOT_FOUND';
    }
}
