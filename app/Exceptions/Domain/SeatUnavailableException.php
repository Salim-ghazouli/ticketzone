<?php
// app/Exceptions/Domain/SeatUnavailableException.php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use Symfony\Component\HttpFoundation\Response;

final class SeatUnavailableException extends DomainException
{
    /**
     * @param list<int> $seatIds
     */
    public static function forSeats(array $seatIds): self
    {
        return new self(
            message: 'One or more requested seats are no longer available.',
            details: ['event_seat_ids' => $seatIds],
        );
    }

    public function httpStatus(): int
    {
        return Response::HTTP_CONFLICT; // 409
    }

    public function errorCode(): string
    {
        return 'SEAT_UNAVAILABLE';
    }
}
