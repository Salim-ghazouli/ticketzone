<?php
// app/Exceptions/Domain/HoldExpiredException.php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use Symfony\Component\HttpFoundation\Response;

final class HoldExpiredException extends DomainException
{
    public static function forOrder(int $orderId): self
    {
        return new self(
            message: 'The temporary seat hold has expired before checkout completion.',
            details: ['order_id' => $orderId],
        );
    }

    public function httpStatus(): int
    {
        return Response::HTTP_CONFLICT; // 409
    }

    public function errorCode(): string
    {
        return 'HOLD_EXPIRED';
    }
}
