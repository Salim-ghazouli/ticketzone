<?php
// app/Exceptions/Domain/OrphanSeatViolationException.php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use Symfony\Component\HttpFoundation\Response;

final class OrphanSeatViolationException extends DomainException
{
    /**
     * @param list<int> $suggestedSeatIds
     */
    public static function withSuggestions(string $rowLabel, array $suggestedSeatIds): self
    {
        return new self(
            message: 'Selection leaves an isolated single seat in the row.',
            details: [
                'row_label' => $rowLabel,
                'suggested_event_seat_ids' => $suggestedSeatIds,
            ],
        );
    }

    public function httpStatus(): int
    {
        return Response::HTTP_UNPROCESSABLE_ENTITY; // 422
    }

    public function errorCode(): string
    {
        return 'ORPHAN_SEAT_VIOLATION';
    }
}
